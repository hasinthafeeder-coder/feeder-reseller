<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use App\Http\Middleware\EnsureResellerAccountAccessible;
use App\Http\Middleware\EnsureResellerRegistrationInvitation;
use Feeder\Core\Authorization\Middleware\PermissionMiddleware;
use Feeder\Core\Http\Middleware\AuthenticateIntegrationGrant;
use Feeder\Core\Http\Middleware\AuthenticateIntegrationService;
use Feeder\Core\Http\Middleware\EnsureIntegrationFeatureEnabled;
use Feeder\Core\Http\Middleware\ThrottleIntegrationGrant;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'permission' => PermissionMiddleware::class,
            'reseller.registration.invitation' => EnsureResellerRegistrationInvitation::class,
            'reseller.account.accessible' => EnsureResellerAccountAccessible::class,
            'integration.service_auth' => AuthenticateIntegrationService::class,
            'integration.grant_auth' => AuthenticateIntegrationGrant::class,
            'integration.feature_enabled' => EnsureIntegrationFeatureEnabled::class,
            'integration.grant_throttle' => ThrottleIntegrationGrant::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn(Request $request) => $request->expectsJson()
                || $request->is('api/integration/*'),
        );
    })->create();
