<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class HealthController extends Controller
{
    /**
     * Lightweight liveness probe — always returns 200 while the process runs.
     */
    public function liveness(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'check' => 'live',
        ]);
    }

    /**
     * Readiness probe — checks database and Redis connectivity without leaking internals.
     */
    public function readiness(): JsonResponse
    {
        $dbOk = $this->checkDatabase();
        $redisOk = $this->checkRedis();
        $allOk = $dbOk && $redisOk;

        return response()->json([
            'status' => $allOk ? 'ok' : 'unhealthy',
            'checks' => [
                'database' => $dbOk ? 'ok' : 'failed',
                'redis' => $redisOk ? 'ok' : 'failed',
            ],
        ], $allOk ? 200 : 503);
    }

    private function checkDatabase(): bool
    {
        try {
            DB::connection()->getPdo();
            DB::select('SELECT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function checkRedis(): bool
    {
        try {
            $pong = Redis::connection()->ping();

            return $pong === true || $pong === 'PONG' || strtoupper((string) $pong) === 'PONG' || $pong === '+PONG';
        } catch (Throwable) {
            return false;
        }
    }
}
