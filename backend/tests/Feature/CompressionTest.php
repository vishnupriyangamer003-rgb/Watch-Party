<?php

namespace Tests\Feature;

use App\Jobs\CompressVideoJob;
use App\Models\CompressionJob;
use App\Models\StorageFile;
use App\Models\User;
use App\Models\Video;
use App\Services\Media\FFmpegService;
use App\Services\Storage\StorageFactory;
use App\Services\Storage\StorageProviderInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class CompressionTest extends TestCase
{
    use RefreshDatabase;

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_ffmpeg_compression_succeeds_on_generated_sample_media(): void
    {
        config(['watchparty.keep_originals' => false]);

        // Generate a tiny 1-second 320x240 sample MP4 using ffmpeg lavfi
        $samplePath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wp_sample_'.uniqid().'.mp4';
        $gen = new Process([
            (string) config('watchparty.ffmpeg_bin', 'ffmpeg'),
            '-y',
            '-f', 'lavfi', '-i', 'testsrc=duration=1:size=320x240:rate=15',
            '-f', 'lavfi', '-i', 'anullsrc=r=44100:cl=mono',
            '-t', '1',
            '-c:v', 'libx264',
            '-c:a', 'aac',
            $samplePath,
        ]);
        $gen->run();
        $this->assertTrue($gen->isSuccessful(), 'Sample media generation failed: '.$gen->getErrorOutput());

        try {
            $sampleSize = (int) filesize($samplePath);
            $user = User::factory()->create();
            $video = Video::create([
                'owner_id' => $user->id,
                'source_type' => 'upload',
                'title' => 'Sample',
                'original_size_bytes' => $sampleSize,
                'mime_type' => 'video/mp4',
                'upload_status' => 'uploaded',
                'processing_status' => 'queued',
            ]);

            $origFile = StorageFile::create([
                'provider' => 'google_drive',
                'provider_file_id' => 'orig-1',
                'storage_path' => 'WatchParty/originals/sample.mp4',
                'video_id' => $video->id,
                'role' => 'original',
                'content_type' => 'video/mp4',
                'size_bytes' => $sampleSize,
                'verification_state' => 'verified',
                'deletion_state' => 'none',
            ]);
            $video->update(['original_file_id' => $origFile->id]);

            $jobRow = CompressionJob::create([
                'video_id' => $video->id,
                'status' => 'queued',
            ]);

            $mockProvider = Mockery::mock(StorageProviderInterface::class);
            $mockProvider->shouldReceive('providerName')->andReturn('google_drive');
            $mockProvider->shouldReceive('downloadFile')
                ->once()
                ->andReturnUsing(function (string $id, string $localPath) use ($samplePath): void {
                    copy($samplePath, $localPath);
                });
            $mockProvider->shouldReceive('uploadProcessedFile')
                ->once()
                ->andReturnUsing(fn (string $localPath) => [
                    'provider_file_id' => 'proc-1',
                    'size_bytes' => (int) filesize($localPath),
                ]);
            $mockProvider->shouldReceive('verifyFile')->once()->andReturn(true);
            $mockProvider->shouldReceive('deleteFile')->once()->with('orig-1')->andReturn(true);

            $mockFactory = Mockery::mock(StorageFactory::class);
            $mockFactory->shouldReceive('provider')->with('google_drive')->andReturn($mockProvider);

            (new CompressVideoJob($jobRow->id))->handle(app(FFmpegService::class), $mockFactory);

            $video->refresh();
            $origFile->refresh();
            $jobRow->refresh();

            $this->assertSame('ready', $video->processing_status);
            $this->assertNotNull($video->processed_file_id);
            $this->assertGreaterThan(0, $video->compressed_size_bytes);
            $this->assertSame(320, $video->width);
            $this->assertSame(240, $video->height);
            $this->assertSame('succeeded', $jobRow->status);
            $this->assertSame('deleted', $origFile->deletion_state);
        } finally {
            if (is_file($samplePath)) {
                @unlink($samplePath);
            }
        }
    }

    public function test_compression_failure_keeps_original_and_allows_retry_with_duplicate_guard(): void
    {
        Queue::fake();

        $owner = User::factory()->create();
        $ownerToken = $owner->createToken('t')->plainTextToken;
        $roomId = $this->asToken($ownerToken)->postJson('/api/rooms', ['name' => 'Comp Room'])->json('room.id');

        $video = Video::create([
            'owner_id' => $owner->id,
            'room_id' => $roomId,
            'source_type' => 'upload',
            'title' => 'Broken Video',
            'original_size_bytes' => 1234,
            'mime_type' => 'video/mp4',
            'upload_status' => 'uploaded',
            'processing_status' => 'none',
        ]);

        $origFile = StorageFile::create([
            'provider' => 'terabox',
            'provider_file_id' => 'orig-fail-1',
            'storage_path' => 'WatchParty/originals/broken.mp4',
            'video_id' => $video->id,
            'role' => 'original',
            'content_type' => 'video/mp4',
            'size_bytes' => 1234,
            'verification_state' => 'verified',
            'deletion_state' => 'none',
        ]);
        $video->update(['original_file_id' => $origFile->id]);

        // Queue compression
        $this->asToken($ownerToken)->postJson("/api/rooms/{$roomId}/videos/{$video->id}/compress")
            ->assertStatus(202);
        Queue::assertPushedOn('compress', CompressVideoJob::class);

        // Duplicate-job guard rejects second request while queued
        $this->asToken($ownerToken)->postJson("/api/rooms/{$roomId}/videos/{$video->id}/compress")
            ->assertStatus(409);

        // Simulate failure during job execution
        $jobRow = CompressionJob::where('video_id', $video->id)->firstOrFail();
        $mockFactory = Mockery::mock(StorageFactory::class);
        $mockFactory->shouldReceive('provider')->andThrow(new \RuntimeException('Simulated download failure'));

        (new CompressVideoJob($jobRow->id))->handle(app(FFmpegService::class), $mockFactory);

        $video->refresh();
        $origFile->refresh();
        $this->assertSame('failed', $video->processing_status);
        $this->assertSame('Simulated download failure', $video->failure_reason);
        // Original is NEVER deleted on failure
        $this->assertSame('none', $origFile->deletion_state);

        // Status endpoint reports honest failure
        $this->asToken($ownerToken)->getJson("/api/rooms/{$roomId}/videos/{$video->id}/compression-status")
            ->assertStatus(200)
            ->assertJsonPath('processing_status', 'failed')
            ->assertJsonPath('job.status', 'failed');

        // Retry endpoint queues a new job
        $this->asToken($ownerToken)->postJson("/api/rooms/{$roomId}/videos/{$video->id}/compress/retry")
            ->assertStatus(202);
    }
}
