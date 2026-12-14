<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agency;
use App\Models\AgencyDomain;
use App\Models\AgencyPayment;
use App\Models\User;
use App\Services\AgencyContext;
use App\Services\UserAgentParser;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminAgencyController extends Controller
{
    public function index()
    {
        $agencies = Agency::with(['domains', 'latestLoginUser'])
            ->withCount([
                'users',
                'users as banned_users_count' => fn ($q) => $q->whereNotNull('banned_at'),
                'owners',
                'tenants',
                'properties',
                'contracts',
                'subscriptionPayments',
            ])
            ->withSum('subscriptionPayments', 'amount')
            ->withMax('users as last_login_at', 'last_login_at')
            ->withMax('users as last_active_at', 'last_active_at')
            ->latest()
            ->get();

        return response()->json($agencies);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'nullable|string|max:120|alpha_dash|unique:agencies,slug',
            'city' => 'nullable|string|max:255',
            'address' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:100',
            'whatsapp' => 'nullable|string|max:100',
            'email' => 'nullable|email|max:255',
            'primary_color' => ['nullable', 'string', 'max:20', 'regex:/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/'],
            'commission_rate' => 'nullable|numeric|min:0|max:100',
            'domain' => 'nullable|string|max:255',
            'admin_name' => 'nullable|string|max:255|required_with:admin_email',
            'admin_email' => 'nullable|email|max:255|unique:users,email|required_with:admin_password',
            'admin_password' => 'nullable|string|min:6|required_with:admin_email',
        ]);

        $normalizedDomain = ! empty($validated['domain'])
            ? AgencyContext::normalizeDomain($validated['domain'])
            : null;

        if ($normalizedDomain && AgencyDomain::where('domain', $normalizedDomain)->exists()) {
            return response()->json([
                'message' => 'El dominio ya está registrado por otra inmobiliaria.',
                'errors' => ['domain' => ['El dominio ya está registrado por otra inmobiliaria.']],
            ], 422);
        }

        $slug = $validated['slug'] ?? Str::slug($validated['name']);
        if (Agency::where('slug', $slug)->exists()) {
            $slug .= '-'.Str::lower(Str::random(4));
        }

        $agency = DB::transaction(function () use ($validated, $slug, $normalizedDomain) {
            $agency = Agency::create([
                'name' => $validated['name'],
                'slug' => $slug,
                'city' => $validated['city'] ?? null,
                'address' => $validated['address'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'whatsapp' => $validated['whatsapp'] ?? null,
                'email' => $validated['email'] ?? null,
                'primary_color' => $validated['primary_color'] ?? null,
                'commission_rate' => $validated['commission_rate'] ?? 10.00,
            ]);

            if ($normalizedDomain) {
                $agency->domains()->create([
                    'domain' => $normalizedDomain,
                    'is_primary' => true,
                    'verified_at' => now(),
                ]);
            }

            if (! empty($validated['admin_email'])) {
                User::create([
                    'agency_id' => $agency->id,
                    'role' => User::ROLE_AGENCY_ADMIN,
                    'name' => $validated['admin_name'],
                    'email' => $validated['admin_email'],
                    'password' => Hash::make($validated['admin_password']),
                ]);
            }

            return $agency;
        });

        return response()->json(
            $agency->load(['domains', 'users'])->loadCount(['users', 'owners', 'tenants', 'properties', 'contracts']),
            201
        );
    }

    public function show(Agency $agency)
    {
        return response()->json(
            $agency->load(['domains', 'users', 'latestLoginUser'])
                ->loadCount(['users', 'owners', 'tenants', 'properties', 'contracts'])
                ->loadMax('users as last_login_at', 'last_login_at')
                ->loadMax('users as last_active_at', 'last_active_at')
        );
    }

    public function update(Request $request, Agency $agency)
    {
        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'slug' => ['sometimes', 'required', 'string', 'max:120', 'alpha_dash', Rule::unique('agencies', 'slug')->ignore($agency->id)],
            'city' => 'nullable|string|max:255',
            'address' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:100',
            'whatsapp' => 'nullable|string|max:100',
            'email' => 'nullable|email|max:255',
            'primary_color' => ['nullable', 'string', 'max:20', 'regex:/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/'],
            'commission_rate' => 'sometimes|numeric|min:0|max:100',
        ]);

        $agency->update($validated);

        return response()->json(
            $agency->fresh()->load('domains')->loadCount(['users', 'owners', 'tenants', 'properties', 'contracts'])
        );
    }

    public function suspend(Agency $agency)
    {
        $agency->suspended_at = now();
        $agency->save();

        return response()->json($agency->fresh()->load('domains'));
    }

    public function activate(Agency $agency)
    {
        $agency->suspended_at = null;
        $agency->save();

        return response()->json($agency->fresh()->load('domains'));
    }

    public function payments(Agency $agency)
    {
        return response()->json([
            'agency' => $this->agencyWithSummary($agency),
            'payments' => $agency->subscriptionPayments()
                ->with('recorder:id,name,email')
                ->orderByDesc('paid_at')
                ->orderByDesc('id')
                ->get(),
        ]);
    }

    public function storePayment(Request $request, Agency $agency)
    {
        $validated = $request->validate([
            'days' => 'required|integer|min:1|max:3650',
            'amount' => 'required|numeric|min:0',
            'paid_at' => 'nullable|date',
            'notes' => 'nullable|string|max:255',
        ]);

        $payment = DB::transaction(function () use ($request, $agency, $validated) {
            $days = (int) $validated['days'];
            $now = now();
            $rawPaidAt = $validated['paid_at'] ?? null;
            $paidAt = $rawPaidAt ? Carbon::parse($rawPaidAt) : $now->copy();
            $isDateOnly = is_string($rawPaidAt) && strlen(trim($rawPaidAt)) <= 10;

            if ($rawPaidAt && $isDateOnly && $paidAt->isSameDay($now)) {
                $paidAt = $now->copy();
            }

            $isBackdated = $rawPaidAt && $paidAt->lt($now->copy()->startOfDay());

            if (! $isBackdated && $agency->subscription_expires_at && $agency->subscription_expires_at->isFuture()) {
                $startsAt = $agency->subscription_expires_at->copy();
                $expiresAt = $startsAt->copy()->addDays($days);
            } else {
                $startsAt = $paidAt->copy();
                $expiresAt = ($isBackdated && $isDateOnly)
                    ? $startsAt->copy()->addDays($days)->endOfDay()
                    : $startsAt->copy()->addDays($days);
            }

            $payment = $agency->subscriptionPayments()->create([
                'recorded_by' => $request->user()?->id,
                'days' => $days,
                'amount' => $validated['amount'],
                'paid_at' => $paidAt,
                'starts_at' => $startsAt,
                'expires_at' => $expiresAt,
                'notes' => isset($validated['notes']) && trim($validated['notes']) !== '' ? trim($validated['notes']) : null,
            ]);

            $latestExpiry = $agency->subscriptionPayments()->max('expires_at');
            $agency->subscription_expires_at = $latestExpiry ? Carbon::parse($latestExpiry) : $expiresAt;

            if (! $agency->subscription_expires_at->isPast()) {
                $agency->suspended_at = null;

                // Si todos los administradores de la inmobiliaria estaban bloqueados (ej. bloqueo legacy por pago), reactivarlos
                $hasActiveAdmin = $agency->users()
                    ->where('role', User::ROLE_AGENCY_ADMIN)
                    ->whereNull('banned_at')
                    ->exists();

                if (! $hasActiveAdmin) {
                    $agency->users()
                        ->where('role', User::ROLE_AGENCY_ADMIN)
                        ->whereNotNull('banned_at')
                        ->update(['banned_at' => null]);
                }
            }

            $agency->save();

            return $payment->load('recorder:id,name,email');
        });

        return response()->json([
            'payment' => $payment,
            'agency' => $this->agencyWithSummary($agency),
        ], 201);
    }

    public function destroyPayment(Agency $agency, AgencyPayment $payment)
    {
        if ($payment->agency_id !== $agency->id) {
            return response()->json(['message' => 'Pago no encontrado para esta inmobiliaria.'], 404);
        }

        DB::transaction(function () use ($agency, $payment) {
            $payment->delete();

            $latestExpiry = $agency->subscriptionPayments()->max('expires_at');
            $agency->subscription_expires_at = $latestExpiry ? Carbon::parse($latestExpiry) : null;
            $agency->save();
        });

        return response()->json([
            'message' => 'Pago eliminado correctamente',
            'agency' => $this->agencyWithSummary($agency),
        ]);
    }

    private function agencyWithSummary(Agency $agency): Agency
    {
        return $agency->fresh()
            ->load(['domains', 'latestLoginUser'])
            ->loadCount([
                'users',
                'users as banned_users_count' => fn ($q) => $q->whereNotNull('banned_at'),
                'owners',
                'tenants',
                'properties',
                'contracts',
                'subscriptionPayments',
            ])
            ->loadSum('subscriptionPayments', 'amount')
            ->loadMax('users as last_login_at', 'last_login_at')
            ->loadMax('users as last_active_at', 'last_active_at');
    }

    public function addDomain(Request $request, Agency $agency)
    {
        $validated = $request->validate([
            'domain' => 'required|string|max:255',
            'is_primary' => 'nullable|boolean',
        ]);

        $normalized = AgencyContext::normalizeDomain($validated['domain']);
        if ($normalized === '' || ! str_contains($normalized, '.')) {
            return response()->json([
                'message' => 'Ingresá un dominio válido (ej. miinmobiliaria.com.ar).',
                'errors' => ['domain' => ['Ingresá un dominio válido (ej. miinmobiliaria.com.ar).']],
            ], 422);
        }

        if (AgencyDomain::where('domain', $normalized)->exists()) {
            return response()->json([
                'message' => 'Ese dominio ya se encuentra asignado.',
                'errors' => ['domain' => ['Ese dominio ya se encuentra asignado.']],
            ], 422);
        }

        $isPrimary = (bool) ($validated['is_primary'] ?? $agency->domains()->count() === 0);

        $domain = DB::transaction(function () use ($agency, $normalized, $isPrimary) {
            if ($isPrimary) {
                $agency->domains()->update(['is_primary' => false]);
            }

            return $agency->domains()->create([
                'domain' => $normalized,
                'is_primary' => $isPrimary,
                'verified_at' => now(),
            ]);
        });

        return response()->json($domain, 201);
    }

    public function removeDomain(Agency $agency, AgencyDomain $domain)
    {
        if ($domain->agency_id !== $agency->id) {
            return response()->json(['message' => 'Dominio no encontrado para esta inmobiliaria.'], 404);
        }

        $domain->delete();

        return response()->json(['message' => 'Dominio eliminado']);
    }

    public function users(Agency $agency)
    {
        return response()->json(
            $agency->users()
                ->orderByRaw('last_login_at IS NULL')
                ->orderByDesc('last_login_at')
                ->latest()
                ->get()
        );
    }

    public function storeUser(Request $request, Agency $agency)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:6',
            'role' => ['nullable', Rule::in([User::ROLE_AGENCY_ADMIN, User::ROLE_AGENCY_USER])],
        ]);

        $user = User::create([
            'agency_id' => $agency->id,
            'role' => $validated['role'] ?? User::ROLE_AGENCY_ADMIN,
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
        ]);

        return response()->json($user, 201);
    }

    public function toggleUserBan(Agency $agency, User $user)
    {
        if ($user->agency_id !== $agency->id) {
            return response()->json(['message' => 'Usuario no encontrado para esta inmobiliaria.'], 404);
        }

        $user->banned_at = $user->isBanned() ? null : now();
        $user->save();

        return response()->json($user->fresh());
    }

    public function sessions(Request $request, Agency $agency)
    {
        $selectedUser = null;
        $userId = $request->query('user_id');

        if ($userId !== null && $userId !== '') {
            $selectedUser = $agency->users()->whereKey((int) $userId)->first();
            if (! $selectedUser) {
                return response()->json(['message' => 'Usuario no encontrado para esta inmobiliaria.'], 404);
            }
        }

        $logsQuery = $agency->loginLogs()
            ->with('user:id,name,email,role')
            ->orderByDesc('logged_in_at')
            ->orderByDesc('id')
            ->limit(30);

        if ($selectedUser) {
            $logsQuery->where('user_id', $selectedUser->id);
        }

        $logs = $logsQuery->get();

        $targetUser = $selectedUser
            ?? $agency->users()
                ->whereNotNull('last_login_at')
                ->orderByDesc('last_login_at')
                ->orderByDesc('id')
                ->first()
            ?? $agency->users()
                ->whereNotNull('last_active_at')
                ->orderByDesc('last_active_at')
                ->orderByDesc('id')
                ->first();

        $latestLog = $logs->first();
        $latestSession = null;

        if ($targetUser || $latestLog) {
            $loginIp = $targetUser?->last_login_ip ?? $latestLog?->ip_address;
            $loginUa = $targetUser?->last_login_user_agent ?? $latestLog?->user_agent;
            $activeIp = $targetUser?->last_active_ip;
            $activeUa = $targetUser?->last_active_user_agent;

            $hasLoginMeta = $loginIp !== null || $loginUa !== null;
            $hasActiveMeta = $activeIp !== null || $activeUa !== null;

            $ipAddress = $hasLoginMeta ? $loginIp : $activeIp;
            $userAgent = $hasLoginMeta ? $loginUa : $activeUa;
            $source = $hasLoginMeta ? 'login' : ($hasActiveMeta ? 'activity' : 'none');

            $latestSession = [
                'user' => $targetUser
                    ? $targetUser->only(['id', 'name', 'email', 'role'])
                    : ($latestLog?->user?->only(['id', 'name', 'email', 'role'])),
                'logged_in_at' => ($targetUser?->last_login_at ?? $latestLog?->logged_in_at)?->toISOString(),
                'last_active_at' => $targetUser?->last_active_at?->toISOString(),
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent,
                'device' => $userAgent !== null ? UserAgentParser::parse($userAgent) : null,
                'source' => $source,
                'last_active_ip' => $activeIp,
                'last_active_user_agent' => $activeUa,
                'last_active_device' => $activeUa !== null ? UserAgentParser::parse($activeUa) : null,
            ];
        }

        return response()->json([
            'agency' => $this->agencyWithSummary($agency),
            'filtered_user' => $selectedUser ? $selectedUser->only(['id', 'name', 'email', 'role']) : null,
            'latest_session' => $latestSession,
            'logs' => $logs,
        ]);
    }
}
