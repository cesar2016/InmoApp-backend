<?php

namespace App\Http\Middleware;

use App\Models\Agency;
use App\Services\AgencyContext;
use App\Services\UserAgentParser;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveAgencyContext
{
    public function __construct(private readonly AgencyContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->context->clear();

        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        if ($user->isSuperAdmin()) {
            $headerAgencyId = $request->header('X-Agency-Id');
            if ($headerAgencyId !== null && $headerAgencyId !== '') {
                if (! ctype_digit((string) $headerAgencyId)) {
                    return response()->json([
                        'message' => 'El encabezado X-Agency-Id debe ser numérico.',
                    ], 400);
                }

                $agency = Agency::find((int) $headerAgencyId);
                if (! $agency) {
                    return response()->json([
                        'message' => 'Inmobiliaria seleccionada no encontrada.',
                    ], 404);
                }

                $this->context->set($agency);
            }

            if (! $request->is('api/logout')) {
                $user->recordActivity(
                    UserAgentParser::resolveClientIp($request),
                    $request->userAgent()
                );
            }

            return $next($request);
        }

        $agency = $user->agency;
        if (! $agency) {
            return response()->json([
                'message' => 'Tu usuario no tiene una inmobiliaria asignada. Contactá al administrador.',
                'code' => 'agency_missing',
            ], 403);
        }

        if ($agency->isBlocked()) {
            return response()->json([
                'message' => $agency->isSubscriptionExpired()
                    ? 'La suscripción de la inmobiliaria ha vencido por falta de pago. Póngase en contacto con el administrador de la plataforma.'
                    : 'Su periodo de prueba GRATUITO o suscripción ha caducado, póngase en contacto con el Server Administrator',
                'code' => 'payment_expired',
            ], 403);
        }

        if (! $request->is('api/logout')) {
            $user->recordActivity(
                UserAgentParser::resolveClientIp($request),
                $request->userAgent()
            );
        }

        $this->context->set($agency);

        return $next($request);
    }
}
