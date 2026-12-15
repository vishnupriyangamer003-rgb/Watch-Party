<?php

namespace App\Services\Media;

use App\Models\StorageFile;
use App\Models\User;
use App\Models\Video;
use App\Models\WatchRoom;
use App\Services\AuditService;
use App\Services\Storage\StorageFactory;
use Throwable;

class VideoRetentionService
{
    public function __construct(
        private readonly StorageFactory $storageFactory,
        private readonly AuditService $audit,
    ) {}

    public function totalHistoryBytes(): int
    {
        return (int) Video::whereNull('deleted_at')
            ->get(['compressed_size_bytes', 'original_size_bytes'])
            ->sum(fn (Video $v) => (int) ($v->compressed_size_bytes ?? $v->original_size_bytes ?? 0));
    }

    /**
     * Prune oldest non-active videos until total stored history is <= video_history_cap_bytes (10 GB default).
     *
     * @return array{deleted_video_ids: list<int>, freed_bytes: int, total_bytes_after: int}
     */
    public function pruneToCap(?int $protectedVideoId = null, ?User $actor = null): array
    {
        $capBytes = (int) config('watchparty.video_history_cap_bytes', 10737418240);
        $totalBytes = $this->totalHistoryBytes();

        if ($totalBytes <= $capBytes) {
            return [
                'deleted_video_ids' => [],
                'freed_bytes' => 0,
                'total_bytes_after' => $totalBytes,
            ];
        }

        $activeRoomVideoIds = WatchRoom::where('status', 'active')
            ->whereNotNull('current_video_id')
            ->pluck('current_video_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($protectedVideoId !== null) {
            $activeRoomVideoIds[] = $protectedVideoId;
        }

        $candidates = Video::whereNull('deleted_at')
            ->whereNotIn('upload_status', ['uploading'])
            ->whereNotIn('processing_status', ['queued', 'processing'])
            ->when(
                $activeRoomVideoIds !== [],
                fn ($q) => $q->whereNotIn('id', array_unique($activeRoomVideoIds))
            )
            ->orderBy('id')
            ->get();

        $deletedIds = [];
        $freedBytes = 0;

        foreach ($candidates as $video) {
            if ($totalBytes <= $capBytes) {
                break;
            }

            $videoBytes = (int) ($video->compressed_size_bytes ?? $video->original_size_bytes ?? 0);
            if ($this->deleteVideoStorageFiles($video)) {
                $video->update(['deleted_at' => now()]);
                $deletedIds[] = $video->id;
                $freedBytes += $videoBytes;
                $totalBytes = max(0, $totalBytes - $videoBytes);

                $this->audit->log(
                    $actor,
                    'video.retention_pruned',
                    'video',
                    $video->id,
                    ['freed_bytes' => $videoBytes, 'cap_bytes' => $capBytes]
                );
            }
        }

        return [
            'deleted_video_ids' => $deletedIds,
            'freed_bytes' => $freedBytes,
            'total_bytes_after' => $totalBytes,
        ];
    }

    private function deleteVideoStorageFiles(Video $video): bool
    {
        $files = StorageFile::where('video_id', $video->id)
            ->where('deletion_state', '!=', 'deleted')
            ->get();

        foreach ($files as $file) {
            try {
                $provider = $this->storageFactory->provider($file->provider);
                $deleted = $provider->deleteFile($file->provider_file_id);
                if (! $deleted) {
                    $file->update(['deletion_state' => 'failed']);

                    return false;
                }
                $file->update(['deletion_state' => 'deleted']);
            } catch (Throwable) {
                $file->update(['deletion_state' => 'failed']);

                return false;
            }
        }

        return true;
    }
}
