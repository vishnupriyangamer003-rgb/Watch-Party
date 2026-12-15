<?php

namespace App\Jobs;

use App\Models\CompressionJob;
use App\Models\StorageFile;
use App\Models\Video;
use App\Services\Media\FFmpegService;
use App\Services\Media\VideoRetentionService;
use App\Services\Storage\StorageFactory;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class CompressVideoJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly int $compressionJobId,
    ) {
        $this->onQueue('compress');
    }

    public function handle(FFmpegService $ffmpeg, StorageFactory $storageFactory): void
    {
        $job = CompressionJob::with('video.originalFile')->find($this->compressionJobId);
        if (! $job || ! $job->video || ! $job->video->originalFile) {
            return;
        }

        if (in_array($job->status, ['succeeded', 'cancelled'], true)) {
            return;
        }

        $video = $job->video;
        $originalFile = $video->originalFile;

        $job->update([
            'status' => 'running',
            'attempts' => $job->attempts + 1,
            'started_at' => now(),
            'error' => null,
        ]);
        $video->update(['processing_status' => 'processing', 'failure_reason' => null]);

        $tmpDir = storage_path('app/private_media/tmp');
        if (! is_dir($tmpDir)) {
            mkdir($tmpDir, 0755, true);
        }

        $uuid = Str::uuid()->toString();
        $inPath = $tmpDir.DIRECTORY_SEPARATOR."{$uuid}_in.mp4";
        $outPath = $tmpDir.DIRECTORY_SEPARATOR."{$uuid}_out.mp4";

        try {
            $provider = $storageFactory->provider($originalFile->provider);
            $provider->downloadFile($originalFile->provider_file_id, $inPath);

            $ffmpeg->compress($inPath, $outPath);
            $meta = $ffmpeg->probe($outPath);
            $compressedSize = (int) filesize($outPath);

            $processedPath = "WatchParty/processed/{$uuid}.mp4";
            $uploaded = $provider->uploadProcessedFile($outPath, $processedPath, 'video/mp4');
            $verified = $provider->verifyFile($uploaded['provider_file_id'], $compressedSize);

            if (! $verified) {
                throw new \RuntimeException('Processed video verification failed.');
            }

            DB::transaction(function () use ($video, $job, $provider, $uploaded, $processedPath, $compressedSize, $meta): void {
                $processedFile = StorageFile::create([
                    'provider' => $provider->providerName(),
                    'provider_file_id' => $uploaded['provider_file_id'],
                    'storage_path' => $processedPath,
                    'video_id' => $video->id,
                    'role' => 'compressed',
                    'content_type' => 'video/mp4',
                    'size_bytes' => $compressedSize,
                    'verification_state' => 'verified',
                    'deletion_state' => 'none',
                ]);

                $video->update([
                    'processed_file_id' => $processedFile->id,
                    'compressed_size_bytes' => $compressedSize,
                    'duration_seconds' => $meta['duration_seconds'],
                    'width' => $meta['width'],
                    'height' => $meta['height'],
                    'processing_status' => 'ready',
                    'failure_reason' => null,
                ]);

                $job->update([
                    'status' => 'succeeded',
                    'finished_at' => now(),
                ]);
            });

            if (! config('watchparty.keep_originals', false)) {
                try {
                    if ($provider->deleteFile($originalFile->provider_file_id)) {
                        $originalFile->update(['deletion_state' => 'deleted']);
                    }
                } catch (Throwable) {
                    // Original stays marked none/failed for Phase 10 cleanup if delete fails.
                }
            }

            try {
                app(VideoRetentionService::class)->pruneToCap($video->id);
            } catch (Throwable) {
                // Retention pruning is best-effort and never fails a completed compression.
            }
        } catch (Throwable $e) {
            // Failure ALWAYS keeps the original file intact and records honest error.
            $video->update([
                'processing_status' => 'failed',
                'failure_reason' => $e->getMessage(),
            ]);

            $job->update([
                'status' => 'failed',
                'error' => $e->getMessage(),
                'finished_at' => now(),
            ]);
        } finally {
            if (is_file($inPath)) {
                @unlink($inPath);
            }
            if (is_file($outPath)) {
                @unlink($outPath);
            }
        }
    }
}
