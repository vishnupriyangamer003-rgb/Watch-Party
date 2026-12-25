<?php

namespace App\Http\Middleware;

use App\Services\Config\EnvironmentModeService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceMaintenanceMode
{
    public function __construct(
        private readonly EnvironmentModeService $envMode,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->envMode->isMaintenance()) {
            return $next($request);
        }

        if (
            $request->is('health*')
            || $request->is('api/accounts/login')
            || $request->is('api/accounts/logout')
            || $request->is('api/admin*')
            || $request->user()?->isSuperAdmin()
        ) {
            return $next($request);
        }

        return response()->json([
            'message' => 'Watch Party is currently in maintenance mode. Please try again later.',
            'mode' => 'maintenance',
        ], 503);
    }
}
