<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StorageProviderSetting;
use Google\Client as GoogleClient;
use Google\Service\Drive;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class GoogleDriveOAuthController extends Controller
{
    public function connect(Request $request): RedirectResponse|JsonResponse
    {
        $credentialsPath = (string) config('watchparty.google_credentials_path');
        if (! is_file($credentialsPath)) {
            return response()->json([
                'message' => "Google credentials file not found at {$credentialsPath}",
            ], 404);
        }

        $state = Str::random(40);
        Cache::put("google_oauth_state:{$state}", [
            'user_id' => $request->user()?->id,
            'created_at' => time(),
        ], 600);

        $client = $this->makeClient($credentialsPath);
        $client->setState($state);
        $authUrl = $client->createAuthUrl();

        if ($request->expectsJson()) {
            return response()->json([
                'auth_url' => $authUrl,
            ]);
        }

        return redirect()->away($authUrl);
    }

    public function callback(Request $request): JsonResponse
    {
        if ($request->filled('error')) {
            return response()->json([
                'message' => 'Google authorization denied: '.$request->string('error'),
            ], 400);
        }

        $state = (string) $request->query('state', '');
        if ($state === '' || Cache::pull("google_oauth_state:{$state}") === null) {
            return response()->json([
                'message' => 'Invalid or expired OAuth state.',
            ], 403);
        }

        $code = (string) $request->query('code', '');
        if ($code === '') {
            return response()->json(['message' => 'Missing authorization code.'], 422);
        }

        $credentialsPath = (string) config('watchparty.google_credentials_path');
        if (! is_file($credentialsPath)) {
            return response()->json([
                'message' => "Google credentials file not found at {$credentialsPath}",
            ], 404);
        }

        $client = $this->makeClient($credentialsPath);
        $token = $client->fetchAccessTokenWithAuthCode($code);

        if (! empty($token['error'])) {
            return response()->json([
                'message' => 'Failed to exchange Google OAuth code.',
                'error' => $token['error_description'] ?? $token['error'],
            ], 400);
        }

        $json = json_decode((string) file_get_contents($credentialsPath), true);
        $web = $json['web'] ?? $json['installed'] ?? [];

        $existing = StorageProviderSetting::firstOrNew(['provider' => 'google_drive']);
        $previous = $existing->hasCredentials() ? $existing->getDecryptedCredentials() : [];

        $mergedCredentials = array_merge($previous, [
            'client_id' => $web['client_id'] ?? ($previous['client_id'] ?? null),
            'client_secret' => $web['client_secret'] ?? ($previous['client_secret'] ?? null),
            'access_token' => $token['access_token'] ?? ($previous['access_token'] ?? null),
            'refresh_token' => $token['refresh_token'] ?? ($previous['refresh_token'] ?? null),
            'expires_in' => $token['expires_in'] ?? 3600,
            'created' => $token['created'] ?? time(),
            'root_folder_id' => config('watchparty.google_root_folder_id'),
        ]);

        StorageProviderSetting::where('provider', '!=', 'google_drive')
            ->update(['is_primary' => false]);

        $existing->is_enabled = true;
        $existing->is_primary = true;
        $existing->setCredentials($mergedCredentials);
        $existing->save();

        return response()->json([
            'status' => 'connected',
            'provider' => 'google_drive',
            'has_refresh_token' => ! empty($mergedCredentials['refresh_token']),
            'root_folder_id' => $mergedCredentials['root_folder_id'],
            'message' => 'Google Drive connected! Videos uploaded in rooms will now be stored in your Drive folders.',
        ]);
    }

    private function makeClient(string $credentialsPath): GoogleClient
    {
        $client = new GoogleClient;
        $client->setAuthConfig($credentialsPath);
        $client->addScope(Drive::DRIVE);
        $client->setAccessType('offline');
        $client->setPrompt('consent');
        $client->setIncludeGrantedScopes(true);

        return $client;
    }
}
