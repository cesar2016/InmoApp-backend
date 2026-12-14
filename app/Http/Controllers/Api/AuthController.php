<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AgencyDomain;
use App\Models\User;
use App\Services\AgencyContext;
use App\Services\UserAgentParser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
            'host' => 'nullable|string',
        ]);

        $user = User::with('agency.domains')->where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            return response()->json([
                'message' => 'Invalid credentials',
            ], 401);
        }

        if ($user->isBanned()) {
            return response()->json([
                'message' => 'Tu usuario se encuentra bloqueado. Póngase en contacto con el administrador de la plataforma.',
                'code' => 'payment_expired',
            ], 403);
        }

        if (! $user->isSuperAdmin()) {
            if (! $user->agency) {
                return response()->json([
                    'message' => 'Tu usuario no tiene una inmobiliaria asignada. Contactá al administrador.',
                    'code' => 'agency_missing',
                ], 403);
            }

            if ($user->agency->isBlocked()) {
                return response()->json([
                    'message' => $user->agency->isSubscriptionExpired()
                        ? 'La suscripción de la inmobiliaria ha vencido por falta de pago. Póngase en contacto con el administrador de la plataforma.'
                        : 'Su periodo de prueba GRATUITO o suscripción ha caducado, póngase en contacto con el Server Administrator',
                    'code' => 'payment_expired',
                ], 403);
            }

            // Si el ingreso ocurre desde un dominio propio registrado, validar pertenencia
            $rawHost = $request->input('host')
                ?: $request->header('X-Agency-Host')
                ?: $request->header('Origin');
            $domain = AgencyContext::normalizeDomain($rawHost);

            if ($domain !== '') {
                $agencyDomain = AgencyDomain::where('domain', $domain)->first();
                if ($agencyDomain && $agencyDomain->agency_id !== $user->agency_id) {
                    return response()->json([
                        'message' => 'Las credenciales no corresponden a esta inmobiliaria.',
                        'code' => 'wrong_agency_domain',
                    ], 403);
                }
            }
        }

        $user->recordLogin(
            UserAgentParser::resolveClientIp($request),
            $request->userAgent()
        );

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'access_token' => $token,
            'token_type' => 'Bearer',
            'user' => $user,
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Logged out',
        ]);
    }

    public function me(Request $request)
    {
        return response()->json($request->user()->load('agency.domains'));
    }
}
