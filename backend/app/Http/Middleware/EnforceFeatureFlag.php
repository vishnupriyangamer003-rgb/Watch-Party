<?php

namespace App\Http\Middleware;

use App\Services\Config\FeatureFlagService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceFeatureFlag
{
    public function __construct(
        private readonly FeatureFlagService $flags,
    ) {}

    public function handle(Request $request, Closure $next, string $featureKey): Response
    {
        if (! $this->flags->isEnabled($featureKey)) {
            return response()->json([
                'message' => "Feature '{$featureKey}' is currently disabled by administrator.",
            ], 403);
        }

        return $next($request);
    }
}
