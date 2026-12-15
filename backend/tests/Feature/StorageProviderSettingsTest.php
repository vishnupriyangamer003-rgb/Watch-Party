<?php

namespace Tests\Feature;

use App\Models\StorageProviderSetting;
use App\Models\User;
use App\Services\Storage\GoogleDriveStorage;
use App\Services\Storage\StorageException;
use App\Services\Storage\StorageFactory;
use App\Services\Storage\TeraBoxStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorageProviderSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_non_admin_cannot_access_storage_provider_switches(): void
    {
        $member = User::factory()->create(['role' => 'member']);
        $token = $member->createToken('t')->plainTextToken;

        $this->asToken($token)->getJson('/api/admin/storage-providers')->assertStatus(403);
        $this->asToken($token)->patchJson('/api/admin/storage-providers/terabox', ['is_enabled' => true])
            ->assertStatus(403);
    }

    public function test_admin_can_toggle_both_terabox_and_google_drive_and_set_primary(): void
    {
        config(['watchparty.storage_backend' => 'terabox']);

        $admin = User::factory()->create(['role' => 'admin']);
        $token = $admin->createToken('t')->plainTextToken;

        // Seeded defaults: both disabled
        $this->asToken($token)->getJson('/api/admin/storage-providers')
            ->assertStatus(200)
            ->assertJsonCount(2, 'storage_providers')
            ->assertJsonPath('storage_providers.0.provider', 'terabox')
            ->assertJsonPath('storage_providers.1.provider', 'google_drive');

        // Enable TeraBox with encrypted credentials (never returned in JSON)
        $this->asToken($token)->patchJson('/api/admin/storage-providers/terabox', [
            'is_enabled' => true,
            'is_primary' => true,
            'credentials' => ['app_key' => 'tb-key', 'access_token' => 'tb-secret-token'],
        ])->assertStatus(200)
            ->assertJsonPath('storage_provider.is_enabled', true)
            ->assertJsonPath('storage_provider.is_primary', true)
            ->assertJsonPath('storage_provider.has_credentials', true)
            ->assertJsonMissing(['credentials_encrypted', 'tb-secret-token']);

        // Enable Google Drive at the same time and make it primary
        $this->asToken($token)->patchJson('/api/admin/storage-providers/google_drive', [
            'is_enabled' => true,
            'is_primary' => true,
            'credentials' => ['client_id' => 'gd-client', 'refresh_token' => 'gd-refresh'],
        ])->assertStatus(200)
            ->assertJsonPath('storage_provider.is_enabled', true)
            ->assertJsonPath('storage_provider.is_primary', true)
            ->assertJsonPath('storage_provider.has_credentials', true);

        // TeraBox stays enabled, but is no longer primary
        $this->assertDatabaseHas('storage_provider_settings', [
            'provider' => 'terabox',
            'is_enabled' => true,
            'is_primary' => false,
        ]);

        // StorageFactory resolves both enabled providers and activeProvider returns GoogleDriveStorage
        $factory = app(StorageFactory::class);
        $this->assertInstanceOf(TeraBoxStorage::class, $factory->provider('terabox'));
        $this->assertInstanceOf(GoogleDriveStorage::class, $factory->provider('google_drive'));
        $this->assertInstanceOf(GoogleDriveStorage::class, $factory->activeProvider());
        $this->assertTrue($factory->provider('terabox')->isConfigured());
        $this->assertTrue($factory->provider('google_drive')->isConfigured());

        // Disabling Google Drive clears its primary flag and factory rejects disabled provider
        $this->asToken($token)->patchJson('/api/admin/storage-providers/google_drive', [
            'is_enabled' => false,
        ])->assertStatus(200)
            ->assertJsonPath('storage_provider.is_enabled', false)
            ->assertJsonPath('storage_provider.is_primary', false);

        $this->assertInstanceOf(TeraBoxStorage::class, $factory->activeProvider());

        $this->expectException(StorageException::class);
        $factory->provider('google_drive');
    }

    public function test_unknown_provider_returns_404(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $token = $admin->createToken('t')->plainTextToken;

        $this->asToken($token)->patchJson('/api/admin/storage-providers/dropbox', ['is_enabled' => true])
            ->assertStatus(404);
    }
}
