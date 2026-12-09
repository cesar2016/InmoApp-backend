<?php

use App\Http\Middleware\EnsureAgencyContext;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\EnsureUserNotBanned;
use App\Http\Middleware\ResolveAgencyContext;
use App\Http\Middleware\ResolvePublicAgency;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Railway/proxies terminan TLS en el edge y reenvían X-Forwarded-Proto: https
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'not.banned' => EnsureUserNotBanned::class,
            'agency.context' => ResolveAgencyContext::class,
            'require.agency' => EnsureAgencyContext::class,
            'super.admin' => EnsureSuperAdmin::class,
            'public.agency' => ResolvePublicAgency::class,
        ]);

        // Garantizar que el contexto de agencia se resuelva ANTES del Route Model Binding
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureAgencyContext::class);
        $middleware->prependToPriorityList(EnsureAgencyContext::class, ResolveAgencyContext::class);
        $middleware->prependToPriorityList(ResolveAgencyContext::class, EnsureUserNotBanned::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, ResolvePublicAgency::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
