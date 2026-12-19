<?php

namespace App\Http\Middleware;

use App\Services\Security\DotDashCodec;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class VerifySignedAppRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->shouldSkip($request)) {
            return $next($request);
        }

        $secret = (string) config('watchparty.api_signing_secret', '');
        if ($secret === '') {
            $secret = (string) config('app.key', '');
        }
        if ($secret === '') {
            return response()->json(['message' => 'API signing secret is not configured.'], 500);
        }

        $timestampRaw = (string) $request->header('X-Wp-Timestamp', '');
        $nonce = (string) $request->header('X-Wp-Nonce', '');
        $dotDashKey = (string) $request->header('X-Wp-Key', '');

        if ($timestampRaw === '' || ! ctype_digit($timestampRaw)) {
            return response()->json(['message' => 'Missing or invalid request timestamp.'], 401);
        }

        $timestamp = (int) $timestampRaw;
        $window = max(10, (int) config('watchparty.api_signature_window_seconds', 60));
        if (abs(time() - $timestamp) > $window) {
            return response()->json(['message' => 'Request signature expired.'], 401);
        }

        if (! preg_match('/^[A-Za-z0-9_-]{12,64}$/', $nonce)) {
            return response()->json(['message' => 'Missing or invalid request nonce.'], 401);
        }

        $providedHex = DotDashCodec::decodeToHex($dotDashKey);
        if ($providedHex === null || strlen($providedHex) !== 64) {
            return response()->json(['message' => 'Malformed Dot-Dash security key.'], 401);
        }

        $path = '/'.ltrim($request->path(), '/');
        if (($apiPos = strpos($path, '/api/')) !== false) {
            $path = substr($path, $apiPos);
        }
        $payload = strtoupper($request->method())."\n".$path."\n".$timestamp."\n".$nonce;
        $expectedHex = hash_hmac('sha256', $payload, $secret);

        if (! hash_equals($expectedHex, $providedHex)) {
            return response()->json(['message' => 'Invalid request signature.'], 401);
        }

        // Allow Range-chunk reuse on authenticated video stream GETs, enforce strict one-time nonce everywhere else.
        $isStreamGet = $request->isMethod('GET') && $request->is('api/rooms/*/videos/*/stream');
        if (! $isStreamGet) {
            $cacheKey = 'wp:nonce:'.hash('sha256', $nonce);
            if (! Cache::add($cacheKey, 1, $window * 2)) {
                return response()->json(['message' => 'Replay detected: nonce already used.'], 401);
            }
        }

        return $next($request);
    }

    private function shouldSkip(Request $request): bool
    {
        if ($request->is('api/google-drive/callback') || $request->is('health*')) {
            return true;
        }

        if (! (bool) config('watchparty.api_signature_required', true)) {
            return true;
        }

        if (app()->environment('testing') && ! $request->headers->has('X-Wp-Test-Enforce')) {
            return true;
        }

        return false;
    }
}
