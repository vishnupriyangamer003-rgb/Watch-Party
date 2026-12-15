<?php

namespace App\Services\Storage;

use Illuminate\Support\Str;

class LocalStorage implements StorageProviderInterface
{
    public function __construct(
        private readonly string $rootPath,
    ) {
        if (! is_dir($this->rootPath)) {
            mkdir($this->rootPath, 0755, true);
        }
    }

    public function providerName(): string
    {
        return 'local';
    }

    public function isConfigured(): bool
    {
        return is_dir($this->rootPath) && is_writable($this->rootPath);
    }

    public function getStorageUsage(): array
    {
        $total = disk_total_space($this->rootPath) ?: null;
        $free = disk_free_space($this->rootPath) ?: null;
        $used = ($total !== null && $free !== null) ? max(0, (int) $total - (int) $free) : null;

        return [
            'total_bytes' => $total !== null ? (int) $total : null,
            'used_bytes' => $used,
            'available_bytes' => $free !== null ? (int) $free : null,
        ];
    }

    public function getFileMetadata(string $fileId): ?array
    {
        $path = $this->resolveSafePath($fileId);
        if (! is_file($path)) {
            return null;
        }

        return [
            'provider_file_id' => $fileId,
            'size_bytes' => (int) filesize($path),
            'content_type' => mime_content_type($path) ?: 'application/octet-stream',
        ];
    }

    public function initResumableUpload(string $storagePath, string $contentType, int $sizeBytes): string
    {
        return 'local://'.Str::uuid()->toString();
    }

    public function downloadFile(string $fileId, string $localPath): void
    {
        $src = $this->resolveSafePath($fileId);
        if (! is_file($src)) {
            throw new StorageException("Local file not found: {$fileId}");
        }
        copy($src, $localPath);
    }

    public function uploadProcessedFile(string $localPath, string $storagePath, string $contentType): array
    {
        $dest = $this->resolveSafePath($storagePath);
        $dir = dirname($dest);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        copy($localPath, $dest);

        return [
            'provider_file_id' => $storagePath,
            'size_bytes' => (int) filesize($dest),
        ];
    }

    public function verifyFile(string $fileId, int $expectedSize): bool
    {
        $path = $this->resolveSafePath($fileId);
        if (! is_file($path)) {
            return false;
        }

        return $expectedSize <= 0 || (int) filesize($path) === $expectedSize;
    }

    public function streamFile(string $fileId, ?string $rangeHeader = null): array
    {
        $path = $this->resolveSafePath($fileId);
        if (! is_file($path)) {
            throw new StorageException("Local file not found: {$fileId}");
        }

        $size = (int) filesize($path);
        $contentType = mime_content_type($path) ?: 'video/mp4';

        if ($rangeHeader !== null && preg_match('/^bytes=(\d*)-(\d*)$/', trim($rangeHeader), $m)) {
            $start = $m[1] !== '' ? (int) $m[1] : 0;
            $end = $m[2] !== '' ? min((int) $m[2], $size - 1) : ($size - 1);
            $start = max(0, min($start, max(0, $size - 1)));
            $length = max(0, $end - $start + 1);

            return [
                'status' => 206,
                'headers' => [
                    'Content-Type' => $contentType,
                    'Content-Length' => (string) $length,
                    'Content-Range' => sprintf('bytes %d-%d/%d', $start, $end, $size),
                ],
                'stream' => function () use ($path, $start, $length): void {
                    $fh = fopen($path, 'rb');
                    if ($fh === false) {
                        return;
                    }
                    fseek($fh, $start);
                    $remaining = $length;
                    while ($remaining > 0 && ! feof($fh)) {
                        $chunk = fread($fh, min(8192, $remaining));
                        if ($chunk === false) {
                            break;
                        }
                        echo $chunk;
                        $remaining -= strlen($chunk);
                    }
                    fclose($fh);
                },
            ];
        }

        return [
            'status' => 200,
            'headers' => [
                'Content-Type' => $contentType,
                'Content-Length' => (string) $size,
            ],
            'stream' => function () use ($path): void {
                readfile($path);
            },
        ];
    }

    public function deleteFile(string $fileId): bool
    {
        $path = $this->resolveSafePath($fileId);
        if (! is_file($path)) {
            return true;
        }

        return @unlink($path);
    }

    private function resolveSafePath(string $relativeId): string
    {
        $clean = ltrim(str_replace(['..', '\\'], ['', '/'], $relativeId), '/');

        return $this->rootPath.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $clean);
    }
}
