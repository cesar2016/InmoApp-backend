<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agency;
use App\Models\AgencyDomain;
use App\Models\User;
use App\Services\AgencyContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminAgencyController extends Controller
{
    public function index()
    {
        $agencies = Agency::with('domains')
            ->withCount(['users', 'owners', 'tenants', 'properties', 'contracts'])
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
            $agency->load(['domains', 'users'])->loadCount(['users', 'owners', 'tenants', 'properties', 'contracts'])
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
        return response()->json($agency->users()->latest()->get());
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
}
