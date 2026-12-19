<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Security\DotDashCodec;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApiSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function signedHeaders(string $method, string $path, string $secret, ?int $timestamp = null, ?string $nonce = null): array
    {
        $ts = $timestamp ?? time();
        $n = $nonce ?? Str::random(24);
        $payload = strtoupper($method)."\n".$path."\n".$ts."\n".$n;
        $hmacHex = hash_hmac('sha256', $payload, $secret);
        $dotDash = DotDashCodec::encodeHex($hmacHex);

        return [
            'X-Wp-Test-Enforce' => '1',
            'X-Wp-Timestamp' => (string) $ts,
            'X-Wp-Nonce' => $n,
            'X-Wp-Key' => $dotDash,
        ];
    }

    public function test_dot_dash_codec_round_trip_and_invalid_input(): void
    {
        $hex = hash('sha256', 'watch-party-secret');
        $encoded = DotDashCodec::encodeHex($hex);

        $this->assertMatchesRegularExpression('/^[.-]+$/', $encoded);
        $this->assertSame(256, strlen($encoded));
        $this->assertSame($hex, DotDashCodec::decodeToHex($encoded));
        $this->assertNull(DotDashCodec::decodeToHex('invalid-01-chars'));
        $this->assertNull(DotDashCodec::decodeToHex('.-.'));
    }

    public function test_timed_dot_dash_key_allows_valid_and_blocks_expired_replayed_and_tampered(): void
    {
        $secret = 'super-secret-signing-key-123';
        config([
            'watchparty.api_signature_required' => true,
            'watchparty.api_signing_secret' => $secret,
            'watchparty.api_signature_window_seconds' => 60,
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('app')->plainTextToken;

        // Missing headers rejected
        $this->withHeaders(['X-Wp-Test-Enforce' => '1'])
            ->withToken($token)
            ->getJson('/api/accounts/me')
            ->assertStatus(401);

        // Valid signed request succeeds and includes security headers
        $nonce = Str::random(24);
        $validHeaders = $this->signedHeaders('GET', '/api/accounts/me', $secret, time(), $nonce);
        $this->withHeaders($validHeaders)
            ->withToken($token)
            ->getJson('/api/accounts/me')
            ->assertStatus(200)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'no-referrer');

        // Replay with same nonce is blocked
        $this->withHeaders($validHeaders)
            ->withToken($token)
            ->getJson('/api/accounts/me')
            ->assertStatus(401);

        // Expired timestamp (> 60s) is blocked
        $expiredHeaders = $this->signedHeaders('GET', '/api/accounts/me', $secret, time() - 120);
        $this->withHeaders($expiredHeaders)
            ->withToken($token)
            ->getJson('/api/accounts/me')
            ->assertStatus(401);

        // Tampered dot-dash key is blocked
        $tamperedHeaders = $this->signedHeaders('GET', '/api/accounts/me', $secret);
        $tamperedHeaders['X-Wp-Key'] = str_repeat('.-', 128);
        $this->withHeaders($tamperedHeaders)
            ->withToken($token)
            ->getJson('/api/accounts/me')
            ->assertStatus(401);

        // Subpath-prefixed URI (e.g. XAMPP /Watch-Party/backend - live/api/...) normalizes to /api/...
        $subpathRequest = \Illuminate\Http\Request::create('/Watch-Party/backend%20-%20live/api/accounts/me', 'GET');
        $subpathHeaders = $this->signedHeaders('GET', '/api/accounts/me', $secret);
        foreach ($subpathHeaders as $k => $v) {
            $subpathRequest->headers->set($k, $v);
        }
        $middleware = new \App\Http\Middleware\VerifySignedAppRequest();
        $res = $middleware->handle($subpathRequest, fn () => response()->json(['ok' => true]));
        $this->assertSame(200, $res->getStatusCode());
    }

    public function test_deactivated_user_is_blocked_even_with_existing_token(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $token = $user->createToken('app')->plainTextToken;

        $this->withToken($token)->getJson('/api/accounts/me')->assertStatus(200);

        $user->update(['is_active' => false]);
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/accounts/me')->assertStatus(403);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_room_join_is_rate_limited_against_brute_force(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('app')->plainTextToken;

        for ($i = 0; $i < 10; $i++) {
            $this->withToken($token)
                ->postJson('/api/rooms/join', ['invite_code' => 'NOPE1234'])
                ->assertStatus(404);
        }

        $this->withToken($token)
            ->postJson('/api/rooms/join', ['invite_code' => 'NOPE1234'])
            ->assertStatus(429);
    }

    public function test_google_drive_oauth_requires_valid_state_and_admin_connect(): void
    {
        $member = User::factory()->create(['role' => 'member']);
        $memberToken = $member->createToken('app')->plainTextToken;

        // Non-admin cannot access admin google-drive connect
        $this->withToken($memberToken)
            ->getJson('/api/admin/google-drive/connect')
            ->assertStatus(403);

        // Callback without valid state is rejected
        $this->getJson('/api/google-drive/callback?code=fake-code')
            ->assertStatus(403);

        $this->getJson('/api/google-drive/callback?code=fake-code&state=invalid-state')
            ->assertStatus(403);
    }
}
