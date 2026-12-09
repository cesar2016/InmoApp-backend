<?php

namespace App\Http\Middleware;

use App\Models\AgencyDomain;
use App\Services\AgencyContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolvePublicAgency
{
    public function __construct(private readonly AgencyContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->context->clear();

        $rawHost = $request->query('host')
            ?: $request->header('X-Agency-Host')
            ?: $request->header('Origin')
            ?: $request->getHost();

        $domain = AgencyContext::normalizeDomain($rawHost);

        if ($domain !== '') {
            $agencyDomain = AgencyDomain::with('agency')
                ->where('domain', $domain)
                ->first();

            if ($agencyDomain && $agencyDomain->agency && ! $agencyDomain->agency->isSuspended()) {
                $this->context->set($agencyDomain->agency);
            }
        }

        return $next($request);
    }
}
