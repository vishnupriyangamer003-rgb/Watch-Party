<?php

namespace Tests\Feature;

use App\Models\StorageFile;
use App\Models\User;
use App\Models\Video;
use App\Services\Storage\StorageException;
use App\Services\Storage\StorageFactory;
use App\Services\Storage\StorageProviderInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class VideoStreamTest extends TestCase
{
    use RefreshDatabase;

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_private_stream_auth_range_206_and_error_handling(): void
    {
        $payload = '0123456789';

        $mockProvider = Mockery::mock(StorageProviderInterface::class);
        $mockProvider->shouldReceive('streamFile')
            ->andReturnUsing(function (string $fileId, ?string $rangeHeader) use ($payload): array {
                if ($rangeHeader === null) {
                    return [
                        'status' => 200,
                        'headers' => [
                            'Content-Type' => 'video/mp4',
                            'Content-Length' => (string) strlen($payload),
                        ],
                        'stream' => function () use ($payload): void {
                            echo $payload;
                        },
                    ];
                }

                preg_match('/bytes=(\d+)-(\d*)/', $rangeHeader, $m);
                $start = (int) $m[1];
                $end = ($m[2] !== '') ? (int) $m[2] : (strlen($payload) - 1);
                $slice = substr($payload, $start, $end - $start + 1);

                return [
                    'status' => 206,
                    'headers' => [
                        'Content-Type' => 'video/mp4',
                        'Content-Length' => (string) strlen($slice),
                        'Content-Range' => sprintf('bytes %d-%d/%d', $start, $end, strlen($payload)),
                    ],
                    'stream' => function () use ($slice): void {
                        echo $slice;
                    },
                ];
            });

        $mockFactory = Mockery::mock(StorageFactory::class);
        $mockFactory->shouldReceive('provider')->with('google_drive')->andReturn($mockProvider);
        $this->app->instance(StorageFactory::class, $mockFactory);

        $owner = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();

        $ownerToken = $owner->createToken('t')->plainTextToken;
        $memberToken = $member->createToken('t')->plainTextToken;
        $outsiderToken = $outsider->createToken('t')->plainTextToken;

        $room = $this->asToken($ownerToken)->postJson('/api/rooms', ['name' => 'Stream Room'])->json('room');
        $roomId = $room['id'];
        $this->asToken($memberToken)->postJson('/api/rooms/join', ['invite_code' => $room['invite_code']])->assertStatus(200);

        $video = Video::create([
            'owner_id' => $owner->id,
            'room_id' => $roomId,
            'source_type' => 'upload',
            'title' => 'Private Video',
            'upload_status' => 'uploaded',
            'processing_status' => 'ready',
        ]);

        $file = StorageFile::create([
            'provider' => 'google_drive',
            'provider_file_id' => 'gd-stream-1',
            'storage_path' => 'WatchParty/processed/stream.mp4',
            'video_id' => $video->id,
            'role' => 'compressed',
            'content_type' => 'video/mp4',
            'size_bytes' => strlen($payload),
            'verification_state' => 'verified',
            'deletion_state' => 'none',
        ]);
        $video->update(['processed_file_id' => $file->id]);

        // Unauthenticated & outsider rejected
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', '')->getJson("/api/rooms/{$roomId}/videos/{$video->id}/stream")
            ->assertStatus(401);
        $this->asToken($outsiderToken)->get("/api/rooms/{$roomId}/videos/{$video->id}/stream")
            ->assertStatus(403);

        // Full 200 stream for active member
        $full = $this->asToken($memberToken)->get("/api/rooms/{$roomId}/videos/{$video->id}/stream");
        $full->assertStatus(200)->assertHeader('Accept-Ranges', 'bytes');
        $this->assertSame('0123456789', $full->streamedContent());

        // Range start, middle, end (206 Partial Content)
        $start = $this->asToken($memberToken)->withHeaders(['Range' => 'bytes=0-3'])
            ->get("/api/rooms/{$roomId}/videos/{$video->id}/stream");
        $start->assertStatus(206)->assertHeader('Content-Range', 'bytes 0-3/10');
        $this->assertSame('0123', $start->streamedContent());

        $mid = $this->asToken($memberToken)->withHeaders(['Range' => 'bytes=4-7'])
            ->get("/api/rooms/{$roomId}/videos/{$video->id}/stream");
        $mid->assertStatus(206)->assertHeader('Content-Range', 'bytes 4-7/10');
        $this->assertSame('4567', $mid->streamedContent());

        $end = $this->asToken($memberToken)->withHeaders(['Range' => 'bytes=8-9'])
            ->get("/api/rooms/{$roomId}/videos/{$video->id}/stream");
        $end->assertStatus(206)->assertHeader('Content-Range', 'bytes 8-9/10');
        $this->assertSame('89', $end->streamedContent());

        // Deleted video -> 410
        $video->update(['deleted_at' => now()]);
        $this->asToken($memberToken)->get("/api/rooms/{$roomId}/videos/{$video->id}/stream")
            ->assertStatus(410);

        // Invalid Range -> 416 (restore video so Range check runs)
        $video->update(['deleted_at' => null]);
        $this->asToken($memberToken)->withHeaders(['Range' => 'invalid'])
            ->get("/api/rooms/{$roomId}/videos/{$video->id}/stream")
            ->assertStatus(416);
    }

    public function test_stream_returns_503_when_provider_fails(): void
    {
        $errFactory = Mockery::mock(StorageFactory::class);
        $errFactory->shouldReceive('provider')->andThrow(new StorageException('Provider throttled'));
        $this->app->instance(StorageFactory::class, $errFactory);

        $owner = User::factory()->create();
        $token = $owner->createToken('t')->plainTextToken;
        $roomId = $this->asToken($token)->postJson('/api/rooms', ['name' => 'Err Room'])->json('room.id');

        $video = Video::create([
            'owner_id' => $owner->id,
            'room_id' => $roomId,
            'source_type' => 'upload',
            'title' => 'Err Video',
            'upload_status' => 'uploaded',
            'processing_status' => 'ready',
        ]);
        $file = StorageFile::create([
            'provider' => 'google_drive',
            'provider_file_id' => 'gd-err-1',
            'storage_path' => 'WatchParty/processed/err.mp4',
            'video_id' => $video->id,
            'role' => 'compressed',
            'content_type' => 'video/mp4',
            'size_bytes' => 100,
            'verification_state' => 'verified',
            'deletion_state' => 'none',
        ]);
        $video->update(['processed_file_id' => $file->id]);

        $this->asToken($token)->get("/api/rooms/{$roomId}/videos/{$video->id}/stream")
            ->assertStatus(503);
    }
}
