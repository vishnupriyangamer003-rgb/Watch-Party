<?php

namespace App\Services\Config;

use App\Models\StorageFile;
use App\Models\StorageMigration;
use App\Models\User;
use App\Services\AuditService;
use App\Services\Storage\StorageFactory;
use Illuminate\Http\Request;
use Throwable;

class StorageManagerService
{
    public function __construct(
        private readonly StorageFactory $factory,
        private readonly AuditService $audit,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function previewMigration(string $source, string $destination): array
    {
        $files = StorageFile::where('provider', $source)
            ->where('deletion_state', 'none')
            ->get();

        return [
            'source_provider' => $source,
            'destination_provider' => $destination,
            'total_files' => $files->count(),
            'total_bytes' => (int) $files->sum('size_bytes'),
            'warning' => 'Source objects are preserved until destination integrity is verified.',
        ];
    }

    public function executeMigration(string $source, string $destination, User $actor, ?Request $request = null): StorageMigration
    {
        $files = StorageFile::where('provider', $source)
            ->where('deletion_state', 'none')
            ->get();

        $migration = StorageMigration::create([
            'source_provider' => $source,
            'destination_provider' => $destination,
            'status' => 'running',
            'total_files' => $files->count(),
            'total_bytes' => (int) $files->sum('size_bytes'),
            'initiated_by' => $actor->id,
        ]);

        $srcProvider = $this->factory->provider($source);
        $destProvider = $this->factory->provider($destination);

        $migrated = 0;
        $failed = 0;
        $errors = [];

        foreach ($files as $file) {
            $tmpPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wp_mig_'.$file->id.'_'.basename($file->storage_path);
            try {
                $srcProvider->downloadFile($file->provider_file_id, $tmpPath);
                $uploaded = $destProvider->uploadProcessedFile($tmpPath, $file->storage_path, $file->content_type);
                $verified = $destProvider->verifyFile($uploaded['provider_file_id'], (int) $file->size_bytes);

                if (! $verified) {
                    throw new \RuntimeException("Destination verification failed for file #{$file->id}");
                }

                $file->update([
                    'provider' => $destination,
                    'provider_file_id' => $uploaded['provider_file_id'],
                    'verification_state' => 'verified',
                ]);
                $migrated++;
            } catch (Throwable $e) {
                $failed++;
                $errors[] = ['file_id' => $file->id, 'error' => $e->getMessage()];
            } finally {
                if (is_file($tmpPath)) {
                    @unlink($tmpPath);
                }
            }
        }

        $migration->update([
            'status' => $failed > 0 && $migrated === 0 ? 'failed' : 'completed',
            'migrated_files' => $migrated,
            'failed_files' => $failed,
            'report' => ['errors' => $errors],
        ]);

        $this->audit->log($actor, 'storage.migration.executed', 'storage_migration', $migration->id, [
            'source' => $source,
            'destination' => $destination,
            'migrated' => $migrated,
            'failed' => $failed,
        ], $request);

        return $migration->fresh();
    }
}
