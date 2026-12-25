<?php

namespace App\Services\Storage;

use App\Models\StorageProviderSetting;

class StorageFactory
{
    public function provider(string $name): StorageProviderInterface
    {
        if ($name === 'local') {
            return new LocalStorage((string) config('watchparty.storage_local_root'));
        }

        if ($name === 'r2') {
            $setting = StorageProviderSetting::where('provider', 'r2')->first();
            $creds = $setting && $setting->hasCredentials()
                ? $setting->getDecryptedCredentials()
                : [];
            $r2 = new CloudflareR2Storage($creds);
            if ($setting && ! $setting->is_enabled && ! $r2->isConfigured()) {
                throw new StorageException("Storage provider 'r2' is disabled.");
            }

            return $r2;
        }

        if ($name === 'b2') {
            $b2 = new BackblazeB2Storage();
            if (! $b2->isConfigured()) {
                throw new StorageException("Storage provider 'b2' is not configured.");
            }

            return $b2;
        }

        $setting = StorageProviderSetting::where('provider', $name)->first();

        if (! $setting || ! $setting->is_enabled) {
            throw new StorageException("Storage provider '{$name}' is disabled.");
        }

        return $this->instantiate($setting);
    }

    public function activeProvider(): StorageProviderInterface
    {
        if (config('watchparty.storage_backend') === 'local') {
            return new LocalStorage((string) config('watchparty.storage_local_root'));
        }

        if (config('watchparty.storage_backend') === 'r2') {
            return $this->provider('r2');
        }

        if (config('watchparty.storage_backend') === 'b2' || config('filesystems.default') === 'b2') {
            return $this->provider('b2');
        }

        $setting = StorageProviderSetting::where('is_enabled', true)
            ->orderByDesc('is_primary')
            ->first();

        if (! $setting) {
            throw new StorageException('No cloud storage provider is enabled by admin.');
        }

        return $this->instantiate($setting);
    }

    private function instantiate(StorageProviderSetting $setting): StorageProviderInterface
    {
        $credentials = $setting->getDecryptedCredentials();

        return match ($setting->provider) {
            'b2' => new BackblazeB2Storage($credentials),
            'r2' => new CloudflareR2Storage($credentials),
            'local' => new LocalStorage((string) config('watchparty.storage_local_root')),
            'terabox' => new TeraBoxStorage($credentials),
            'google_drive' => new GoogleDriveStorage($credentials),
            default => throw new StorageException("Unknown storage provider: {$setting->provider}"),
        };
    }
}
