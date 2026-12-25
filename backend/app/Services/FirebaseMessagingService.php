<?php

namespace App\Services;

use App\Models\DeviceToken;
use App\Models\User;
use App\Services\Config\EnvironmentModeService;
use App\Services\Config\FeatureFlagService;
use App\Services\Config\SystemSettingService;
use Google\Client as GoogleClient;
use GuzzleHttp\Client;
use Throwable;

class FirebaseMessagingService
{
    public function __construct(
        private readonly EnvironmentModeService $envMode,
        private readonly FeatureFlagService $flags,
        private readonly SystemSettingService $settings,
    ) {}

    public function registerToken(User $user, string $token, string $platform = 'android', ?string $deviceName = null): DeviceToken
    {
        $maxDevices = max(1, (int) $this->settings->get('users.max_devices_per_user', 5));

        $record = DeviceToken::updateOrCreate(
            ['user_id' => $user->id, 'token' => $token],
            [
                'platform' => $platform,
                'device_name' => $deviceName,
                'last_used_at' => now(),
            ]
        );

        $excessIds = DeviceToken::where('user_id', $user->id)
            ->orderByDesc('last_used_at')
            ->skip($maxDevices)
            ->take(50)
            ->pluck('id');

        if ($excessIds->isNotEmpty()) {
            DeviceToken::whereIn('id', $excessIds)->delete();
        }

        return $record;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{sent: int, preview: bool, reason?: string}
     */
    public function sendToUser(User $user, string $title, string $body, array $data = []): array
    {
        if (! $this->flags->isEnabled('push_notifications') || ! config('watchparty.fcm_enabled', false)) {
            return ['sent' => 0, 'preview' => true, 'reason' => 'Push notifications disabled'];
        }

        if (app()->environment('testing') || $this->envMode->isLocalTesting()) {
            return ['sent' => 0, 'preview' => true, 'reason' => 'Local testing preview mode'];
        }

        $projectId = (string) env('FCM_PROJECT_ID', '');
        $credsPath = (string) env('FCM_CREDENTIALS_PATH', '');
        if ($projectId === '' || $credsPath === '' || ! is_file($credsPath)) {
            return ['sent' => 0, 'preview' => false, 'reason' => 'FCM credentials not configured'];
        }

        $tokens = DeviceToken::where('user_id', $user->id)->get();
        if ($tokens->isEmpty()) {
            return ['sent' => 0, 'preview' => false, 'reason' => 'No registered device tokens'];
        }

        try {
            $google = new GoogleClient;
            $google->setAuthConfig($credsPath);
            $google->addScope('https://www.googleapis.com/auth/firebase.messaging');
            $accessToken = $google->fetchAccessTokenWithAssertion()['access_token'] ?? '';
        } catch (Throwable $e) {
            return ['sent' => 0, 'preview' => false, 'reason' => $e->getMessage()];
        }

        if ($accessToken === '') {
            return ['sent' => 0, 'preview' => false, 'reason' => 'Unable to acquire FCM access token'];
        }

        $http = new Client(['timeout' => 10, 'http_errors' => false]);
        $sent = 0;

        foreach ($tokens as $dt) {
            $resp = $http->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", [
                'headers' => [
                    'Authorization' => "Bearer {$accessToken}",
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    'message' => [
                        'token' => $dt->token,
                        'notification' => ['title' => $title, 'body' => $body],
                        'data' => array_map('strval', $data),
                    ],
                ],
            ]);

            if ($resp->getStatusCode() >= 200 && $resp->getStatusCode() < 300) {
                $dt->update(['last_used_at' => now()]);
                $sent++;
            } elseif ($resp->getStatusCode() === 404 || $resp->getStatusCode() === 400) {
                $dt->delete();
            }
        }

        return ['sent' => $sent, 'preview' => false];
    }
}
