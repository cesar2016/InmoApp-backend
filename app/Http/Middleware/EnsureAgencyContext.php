<?php

namespace App\Http\Middleware;

use App\Services\AgencyContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAgencyContext
{
    public function __construct(private readonly AgencyContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->context->has()) {
            return response()->json([
                'message' => 'Debe seleccionar una inmobiliaria activa para realizar esta operación.',
                'code' => 'agency_required',
            ], 403);
        }

        return $next($request);
    }
}
