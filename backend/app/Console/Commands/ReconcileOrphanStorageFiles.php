<?php

namespace App\Console\Commands;

use App\Jobs\ProcessDeletionJob;
use App\Models\DeletionJob;
use App\Models\StorageFile;
use App\Services\AuditService;
use Illuminate\Console\Command;

class ReconcileOrphanStorageFiles extends Command
{
    protected $signature = 'watchparty:reconcile-orphans';

    protected $description = 'Discover orphaned storage_files and queue verified deletion jobs.';

    public function handle(AuditService $audit): int
    {
        $orphans = StorageFile::where('deletion_state', 'none')
            ->where(function ($q): void {
                $q->where(function ($q2): void {
                    $q2->whereNull('video_id')->where('role', '!=', 'avatar');
                })->orWhereHas('video', function ($vq): void {
                    $vq->whereNotNull('deleted_at');
                });
            })
            ->get();

        $queued = 0;

        foreach ($orphans as $file) {
            $exists = DeletionJob::where('target_type', 'storage_file')
                ->where('target_id', $file->id)
                ->whereIn('status', ['pending', 'deleting'])
                ->exists();

            if ($exists) {
                continue;
            }

            $job = DeletionJob::create([
                'target_type' => 'storage_file',
                'target_id' => $file->id,
                'status' => 'pending',
                'attempts' => 0,
                'max_attempts' => 5,
            ]);

            ProcessDeletionJob::dispatch($job->id);

            $audit->log(
                null,
                'storage.orphan_reconciled',
                'storage_file',
                $file->id,
                ['deletion_job_id' => $job->id]
            );

            $queued++;
        }

        $this->info("Queued {$queued} orphan deletion job(s).");

        return self::SUCCESS;
    }
}
