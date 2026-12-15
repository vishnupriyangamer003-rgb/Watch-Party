<?php

namespace Tests\Feature;

use App\Models\StorageFile;
use App\Models\User;
use App\Models\Video;
use App\Models\WatchRoom;
use App\Services\Storage\StorageFactory;
use App\Services\Storage\StorageProviderInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class VideoRetentionTest extends TestCase
{
    use RefreshDatabase;

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_default_history_cap_is_10gb(): void
    {
        $this->assertSame(10737418240, (int) config('watchparty.video_history_cap_bytes'));
    }

    public function test_prune_deletes_oldest_unwanted_videos_and_preserves_active_room_video(): void
    {
        config(['watchparty.video_history_cap_bytes' => 1000]);

        $admin = User::factory()->create(['role' => 'admin']);
        $adminToken = $admin->createToken('t')->plainTextToken;

        $activeRoom = WatchRoom::create([
            'owner_id' => $admin->id,
            'name' => 'Active Stream',
            'invite_code' => 'ACT10001',
            'status' => 'active',
        ]);

        // Oldest video (400 bytes) — NOT active -> should be pruned
        $v1 = Video::create([
            'owner_id' => $admin->id,
            'source_type' => 'upload',
            'title' => 'Old 1',
            'compressed_size_bytes' => 400,
            'upload_status' => 'uploaded',
            'processing_status' => 'ready',
        ]);
        $f1 = StorageFile::create([
            'provider' => 'google_drive',
            'provider_file_id' => 'gd-old-1',
            'storage_path' => 'WatchParty/processed/old1.mp4',
            'video_id' => $v1->id,
            'role' => 'compressed',
            'content_type' => 'video/mp4',
            'size_bytes' => 400,
            'verification_state' => 'verified',
            'deletion_state' => 'none',
        ]);

        // Second video (500 bytes) — ACTIVE in activeRoom -> must be preserved!
        $v2 = Video::create([
            'owner_id' => $admin->id,
            'room_id' => $activeRoom->id,
            'source_type' => 'upload',
            'title' => 'Active Video',
            'compressed_size_bytes' => 500,
            'upload_status' => 'uploaded',
            'processing_status' => 'ready',
        ]);
        $activeRoom->update(['current_video_id' => $v2->id]);

        // Third video (400 bytes) — newest -> stays once v1 (400) is pruned (500+400 = 900 <= 1000)
        $v3 = Video::create([
            'owner_id' => $admin->id,
            'source_type' => 'upload',
            'title' => 'Recent Video',
            'compressed_size_bytes' => 400,
            'upload_status' => 'uploaded',
            'processing_status' => 'ready',
        ]);

        $mockProvider = Mockery::mock(StorageProviderInterface::class);
        $mockProvider->shouldReceive('deleteFile')->once()->with('gd-old-1')->andReturn(true);

        $mockFactory = Mockery::mock(StorageFactory::class);
        $mockFactory->shouldReceive('provider')->with('google_drive')->andReturn($mockProvider);
        $this->app->instance(StorageFactory::class, $mockFactory);

        $resp = $this->asToken($adminToken)->postJson('/api/admin/storage/prune');

        $resp->assertStatus(200)
            ->assertJsonPath('deleted_video_ids', [$v1->id])
            ->assertJsonPath('freed_bytes', 400)
            ->assertJsonPath('total_bytes_after', 900);

        $this->assertNotNull($v1->fresh()->deleted_at);
        $this->assertNull($v2->fresh()->deleted_at);
        $this->assertNull($v3->fresh()->deleted_at);
        $this->assertSame('deleted', $f1->fresh()->deletion_state);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'video.retention_pruned',
            'target_type' => 'video',
            'target_id' => $v1->id,
        ]);
    }
}
