<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Storage\StorageFactory;
use App\Services\Storage\StorageProviderInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Mockery;
use Tests\TestCase;

class VideoUploadTest extends TestCase
{
    use RefreshDatabase;

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_upload_init_progress_complete_and_resumable_uri_redaction(): void
    {
        $mockProvider = Mockery::mock(StorageProviderInterface::class);
        $mockProvider->shouldReceive('providerName')->andReturn('google_drive');
        $mockProvider->shouldReceive('initResumableUpload')
            ->once()
            ->andReturn('https://secret-resumable-session.example/upload/abc');
        $mockProvider->shouldReceive('verifyFile')
            ->once()
            ->with('gd-file-123', 1048576)
            ->andReturn(true);

        $mockFactory = Mockery::mock(StorageFactory::class);
        $mockFactory->shouldReceive('activeProvider')->andReturn($mockProvider);
        $this->app->instance(StorageFactory::class, $mockFactory);

        $owner = User::factory()->create();
        $member = User::factory()->create();
        $ownerToken = $owner->createToken('t')->plainTextToken;
        $memberToken = $member->createToken('t')->plainTextToken;

        $room = $this->asToken($ownerToken)->postJson('/api/rooms', ['name' => 'Upload Room'])->json('room');
        $roomId = $room['id'];
        $this->asToken($memberToken)->postJson('/api/rooms/join', ['invite_code' => $room['invite_code']])->assertStatus(200);

        // Regular member cannot initiate upload
        $this->asToken($memberToken)->postJson("/api/rooms/{$roomId}/videos/upload/init", [
            'title' => 'Blocked',
            'filename' => 'movie.mp4',
            'mime_type' => 'video/mp4',
            'size_bytes' => 1048576,
        ])->assertStatus(403);

        // Owner initiates upload; resumable_uri must never be exposed in JSON
        $init = $this->asToken($ownerToken)->postJson("/api/rooms/{$roomId}/videos/upload/init", [
            'title' => 'Movie Night',
            'filename' => 'movie.mp4',
            'mime_type' => 'video/mp4',
            'size_bytes' => 1048576,
        ])->assertStatus(201)
            ->assertJsonPath('video.upload_status', 'uploading')
            ->assertJsonPath('upload.provider', 'google_drive')
            ->assertJsonMissing(['resumable_uri', 'https://secret-resumable-session.example/upload/abc']);

        $videoId = $init->json('video.id');

        // Progress update
        $this->asToken($ownerToken)->postJson("/api/rooms/{$roomId}/videos/{$videoId}/upload/progress", [
            'bytes_sent' => 524288,
        ])->assertStatus(200)
            ->assertJsonPath('upload.bytes_sent', 524288);

        // Complete & verify
        $this->asToken($ownerToken)->postJson("/api/rooms/{$roomId}/videos/{$videoId}/upload/complete", [
            'provider_file_id' => 'gd-file-123',
            'storage_path' => 'WatchParty/originals/movie.mp4',
        ])->assertStatus(200)
            ->assertJsonPath('video.upload_status', 'uploaded')
            ->assertJsonPath('video.processing_status', 'queued');

        $this->assertDatabaseHas('storage_files', [
            'provider' => 'google_drive',
            'provider_file_id' => 'gd-file-123',
            'verification_state' => 'verified',
        ]);
    }

    public function test_upload_rejects_unsupported_extension_and_quota_overflow(): void
    {
        config(['watchparty.storage_user_quota_bytes' => 1000]);

        $owner = User::factory()->create();
        $ownerToken = $owner->createToken('t')->plainTextToken;
        $roomId = $this->asToken($ownerToken)->postJson('/api/rooms', ['name' => 'Quota Room'])->json('room.id');

        // Unsupported extension
        $this->asToken($ownerToken)->postJson("/api/rooms/{$roomId}/videos/upload/init", [
            'title' => 'Bad Ext',
            'filename' => 'script.exe',
            'mime_type' => 'video/mp4',
            'size_bytes' => 500,
        ])->assertStatus(422);

        // Exceeds quota
        $this->asToken($ownerToken)->postJson("/api/rooms/{$roomId}/videos/upload/init", [
            'title' => 'Too Big',
            'filename' => 'big.mp4',
            'mime_type' => 'video/mp4',
            'size_bytes' => 1500,
        ])->assertStatus(422);
    }

    public function test_direct_video_upload_plays_immediately_and_notifies_members(): void
    {
        config(['watchparty.storage_backend' => 'local']);

        $owner = User::factory()->create();
        $member = User::factory()->create();
        $ownerToken = $owner->createToken('t')->plainTextToken;
        $memberToken = $member->createToken('t')->plainTextToken;

        $room = $this->asToken($ownerToken)->postJson('/api/rooms', ['name' => 'Mobile Upload Room'])->json('room');
        $roomId = $room['id'];
        $this->asToken($memberToken)->postJson('/api/rooms/join', ['invite_code' => $room['invite_code']])->assertStatus(200);

        $file = UploadedFile::fake()->create('party.mp4', 256, 'video/mp4');

        // Member cannot upload
        $this->asToken($memberToken)->post("/api/rooms/{$roomId}/videos/upload", [
            'video' => $file,
            'title' => 'Member Upload',
        ])->assertStatus(403);

        // Owner uploads and auto-plays
        $resp = $this->asToken($ownerToken)->post("/api/rooms/{$roomId}/videos/upload", [
            'video' => $file,
            'title' => 'Mobile Party Video',
            'auto_play' => 1,
        ]);

        $resp->assertStatus(201)
            ->assertJsonPath('video.upload_status', 'uploaded')
            ->assertJsonPath('video.processing_status', 'ready')
            ->assertJsonPath('playback.is_playing', true);

        $videoId = $resp->json('video.id');

        $this->asToken($memberToken)->postJson("/api/rooms/{$roomId}/playback/heartbeat")
            ->assertStatus(200)
            ->assertJsonPath('video_id', $videoId)
            ->assertJsonPath('is_playing', true);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $member->id,
            'type' => 'stream_started',
            'title' => 'Stream started',
        ]);
    }

    public function test_direct_video_upload_with_schedule_auto_starts_at_scheduled_time(): void
    {
        config(['watchparty.storage_backend' => 'local']);

        $owner = User::factory()->create();
        $member = User::factory()->create();
        $ownerToken = $owner->createToken('t')->plainTextToken;
        $memberToken = $member->createToken('t')->plainTextToken;

        $room = $this->asToken($ownerToken)->postJson('/api/rooms', ['name' => 'Scheduled Room'])->json('room');
        $roomId = $room['id'];
        $this->asToken($memberToken)->postJson('/api/rooms/join', ['invite_code' => $room['invite_code']])->assertStatus(200);

        $file = UploadedFile::fake()->create('scheduled.mp4', 128, 'video/mp4');
        $scheduledAt = now()->addMinutes(5)->toIso8601String();

        $resp = $this->asToken($ownerToken)->post("/api/rooms/{$roomId}/videos/upload", [
            'video' => $file,
            'title' => 'Scheduled Movie',
            'scheduled_start_at' => $scheduledAt,
        ]);

        $resp->assertStatus(201)
            ->assertJsonPath('playback.is_playing', false);

        $videoId = $resp->json('video.id');

        // Not started yet
        $this->assertDatabaseMissing('notifications', [
            'user_id' => $member->id,
            'type' => 'stream_started',
        ]);

        // Travel past scheduled time and trigger heartbeat
        $this->travel(6)->minutes();

        $this->asToken($memberToken)->postJson("/api/rooms/{$roomId}/playback/heartbeat")
            ->assertStatus(200)
            ->assertJsonPath('video_id', $videoId)
            ->assertJsonPath('is_playing', true)
            ->assertJsonPath('scheduled_start_at', null);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $member->id,
            'type' => 'stream_started',
        ]);
    }
}
