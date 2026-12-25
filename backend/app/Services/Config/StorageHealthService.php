<?php

namespace App\Services\Config;

use App\Models\StorageProviderSetting;
use App\Services\Storage\CloudflareR2Storage;
use App\Services\Storage\StorageFactory;
use Throwable;

class StorageHealthService
{
    public function __construct(
        private readonly StorageFactory $factory,
    ) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function providersStatus(): array
    {
        $dbSettings = StorageProviderSetting::all()->keyBy('provider');
        $providers = ['r2', 'local', 'google_drive'];
        $results = [];

        foreach ($providers as $name) {
            $setting = $dbSettings->get($name);
            $configured = false;
            $error = null;

            try {
                $instance = $this->factory->provider($name);
                $configured = $instance->isConfigured();
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }

            $results[] = [
                'provider' => $name,
                'is_enabled' => $name === 'local'
                    ? (config('watchparty.storage_backend') === 'local' || (bool) ($setting?->is_enabled ?? false))
                    : (bool) ($setting?->is_enabled ?? (config('watchparty.storage_backend') === $name)),
                'is_primary' => config('watchparty.storage_backend') === $name || (bool) ($setting?->is_primary ?? false),
                'is_configured' => $configured,
                'status' => $configured ? 'ready' : 'not_configured',
                'last_error' => $error,
            ];
        }

        return $results;
    }

    /**
     * @return array{ok: bool, provider: string, message: string}
     */
    public function testProvider(string $name): array
    {
        try {
            $provider = $this->factory->provider($name);
            if (! $provider->isConfigured()) {
                return ['ok' => false, 'provider' => $name, 'message' => 'Provider is not configured.'];
            }
            if ($provider instanceof CloudflareR2Storage) {
                $ok = $provider->testConnection();

                return [
                    'ok' => $ok,
                    'provider' => $name,
                    'message' => $ok ? 'Cloudflare R2 bucket reachable.' : 'Cloudflare R2 connection check failed.',
                ];
            }

            return ['ok' => true, 'provider' => $name, 'message' => "Provider '{$name}' is configured."];
        } catch (Throwable $e) {
            return ['ok' => false, 'provider' => $name, 'message' => $e->getMessage()];
        }
    }
}
