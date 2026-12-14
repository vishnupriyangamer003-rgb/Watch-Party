<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_liveness_returns_200(): void
    {
        $response = $this->getJson('/health/live');

        $response->assertStatus(200)
            ->assertExactJson([
                'status' => 'ok',
                'check' => 'live',
            ]);
    }

    public function test_readiness_returns_documented_structure_when_healthy(): void
    {
        DB::shouldReceive('connection->getPdo')->once()->andReturn(new \stdClass());
        DB::shouldReceive('select')->with('SELECT 1')->once()->andReturn([]);
        Redis::shouldReceive('connection->ping')->once()->andReturn('PONG');

        $response = $this->getJson('/health');

        $response->assertStatus(200)
            ->assertExactJson([
                'status' => 'ok',
                'checks' => [
                    'database' => 'ok',
                    'redis' => 'ok',
                ],
            ]);
    }

    public function test_readiness_returns_503_when_dependency_fails_without_leaking_errors(): void
    {
        DB::shouldReceive('connection->getPdo')->once()->andThrow(new \RuntimeException('Sensitive DB host info'));
        Redis::shouldReceive('connection->ping')->once()->andThrow(new \RuntimeException('Sensitive Redis password'));

        $response = $this->getJson('/health');

        $response->assertStatus(503)
            ->assertExactJson([
                'status' => 'unhealthy',
                'checks' => [
                    'database' => 'failed',
                    'redis' => 'failed',
                ],
            ]);
    }
}
