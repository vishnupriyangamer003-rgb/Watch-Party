<?php

namespace App\Jobs;

use App\Models\DeletionJob;
use App\Models\StorageFile;
use App\Models\Video;
use App\Services\AuditService;
use App\Services\Storage\StorageFactory;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;
use Throwable;

class ProcessDeletionJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly int $deletionJobId,
    ) {
        $this->onQueue('delete');
    }

    public function handle(StorageFactory $storageFactory, AuditService $audit): void
    {
        $job = DeletionJob::find($this->deletionJobId);
        if (! $job || $job->status === 'verified') {
            return;
        }

        $job->update([
            'status' => 'deleting',
            'attempts' => $job->attempts + 1,
            'last_error' => null,
        ]);

        $files = $this->resolveFiles($job);
        $errors = [];

        foreach ($files as $file) {
            if ($file->deletion_state === 'deleted') {
                continue;
            }

            $file->update(['deletion_state' => 'deleting']);

            try {
                $provider = $storageFactory->provider($file->provider);
                $deleted = $provider->deleteFile($file->provider_file_id);
                if (! $deleted) {
                    throw new \RuntimeException("Provider returned false deleting {$file->provider_file_id}");
                }

                // Verify gone before marking deleted
                $meta = $provider->getFileMetadata($file->provider_file_id);
                if ($meta !== null) {
                    throw new \RuntimeException("Verification failed: {$file->provider_file_id} still exists");
                }

                $file->update(['deletion_state' => 'deleted']);
            } catch (Throwable $e) {
                $file->update(['deletion_state' => 'failed']);
                $errors[] = $e->getMessage();
            }
        }

        if ($errors !== []) {
            $exhausted = $job->attempts >= $job->max_attempts;
            $backoffSeconds = (int) min(3600, 30 * (2 ** max(0, $job->attempts - 1)));

            $job->update([
                'status' => $exhausted ? 'failed' : 'pending',
                'last_error' => implode('; ', $errors),
                'next_retry_at' => $exhausted ? null : now()->addSeconds($backoffSeconds),
            ]);

            return;
        }

        $job->update([
            'status' => 'verified',
            'next_retry_at' => null,
            'last_error' => null,
        ]);

        $audit->log(
            null,
            'deletion.verified',
            $job->target_type,
            $job->target_id,
            ['deletion_job_id' => $job->id, 'files_count' => $files->count()]
        );
    }

    /**
     * @return Collection<int, StorageFile>
     */
    private function resolveFiles(DeletionJob $job): Collection
    {
        return match ($job->target_type) {
            'storage_file' => StorageFile::where('id', $job->target_id)->get(),
            'video' => StorageFile::where('video_id', $job->target_id)->get(),
            'room' => StorageFile::whereIn(
                'video_id',
                Video::where('room_id', $job->target_id)->pluck('id')
            )->get(),
            'account' => StorageFile::whereIn(
                'video_id',
                Video::where('owner_id', $job->target_id)->pluck('id')
            )->get(),
            default => collect(),
        };
    }
}
