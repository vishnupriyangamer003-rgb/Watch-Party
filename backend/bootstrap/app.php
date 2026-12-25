<?php

use App\Http\Middleware\EnforceFeatureFlag;
use App\Http\Middleware\EnforceMaintenanceMode;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\VerifySignedAppRequest;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->append(SecurityHeaders::class);
        $middleware->alias([
            'feature' => EnforceFeatureFlag::class,
        ]);
        $middleware->api(prepend: [
            VerifySignedAppRequest::class,
            EnforceMaintenanceMode::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
