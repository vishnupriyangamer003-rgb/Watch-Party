<?php

namespace App\Services\Storage;

use App\Models\StorageProviderSetting;

class StorageFactory
{
    public function provider(string $name): StorageProviderInterface
    {
        $setting = StorageProviderSetting::where('provider', $name)->first();

        if (! $setting || ! $setting->is_enabled) {
            throw new StorageException("Storage provider '{$name}' is disabled.");
        }

        return $this->instantiate($setting);
    }

    public function activeProvider(): StorageProviderInterface
    {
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
            'terabox' => new TeraBoxStorage($credentials),
            'google_drive' => new GoogleDriveStorage($credentials),
            default => throw new StorageException("Unknown storage provider: {$setting->provider}"),
        };
    }
}
