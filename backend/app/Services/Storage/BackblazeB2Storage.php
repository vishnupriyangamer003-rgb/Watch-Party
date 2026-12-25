<?php

namespace App\Services\Storage;

use Aws\S3\S3Client;
use Illuminate\Support\Facades\Storage;
use Throwable;

class BackblazeB2Storage implements StorageProviderInterface
{
    private ?S3Client $s3Client = null;

    /**
     * @param  array<string, mixed>  $credentials
     */
    public function __construct(
        private readonly array $credentials = [],
    ) {}

    public function providerName(): string
    {
        return 'b2';
    }

    public function isConfigured(): bool
    {
        return $this->endpoint() !== ''
            && $this->bucket() !== ''
            && $this->region() !== ''
            && $this->keyId() !== ''
            && $this->applicationKey() !== '';
    }

    public function testConnection(): bool
    {
        $this->ensureConfigured();

        $result = $this->client()->listObjectsV2([
            'Bucket' => $this->bucket(),
            'MaxKeys' => 1,
        ]);

        $status = (int) ($result['@metadata']['statusCode'] ?? 0);

        return $status >= 200 && $status < 300;
    }

    public function getStorageUsage(): array
    {
        $this->ensureConfigured();

        return [
            'total_bytes' => null,
            'used_bytes' => null,
            'available_bytes' => null,
        ];
    }

    public function getFileMetadata(string $fileId): ?array
    {
        $this->ensureConfigured();
        $key = ltrim($fileId, '/');

        try {
            $result = $this->client()->headObject([
                'Bucket' => $this->bucket(),
                'Key' => $key,
            ]);

            return [
                'provider_file_id' => $key,
                'size_bytes' => (int) ($result['ContentLength'] ?? 0),
                'content_type' => (string) ($result['ContentType'] ?? 'application/octet-stream'),
            ];
        } catch (Throwable) {
            return null;
        }
    }

    public function initResumableUpload(string $storagePath, string $contentType, int $sizeBytes): string
    {
        $this->ensureConfigured();

        return $this->createPresignedUploadUrl($storagePath, $contentType, 7200);
    }

    public function createPresignedUploadUrl(string $objectKey, string $contentType, int $expiresSeconds = 900): string
    {
        $this->ensureConfigured();
        $key = ltrim($objectKey, '/');

        $cmd = $this->client()->getCommand('PutObject', [
            'Bucket' => $this->bucket(),
            'Key' => $key,
            'ContentType' => $contentType,
        ]);

        return (string) $this->client()->createPresignedRequest($cmd, "+{$expiresSeconds} seconds")->getUri();
    }

    public function createPresignedDownloadUrl(string $objectKey, int $expiresSeconds = 1800): string
    {
        $this->ensureConfigured();
        $key = ltrim($objectKey, '/');

        $cmd = $this->client()->getCommand('GetObject', [
            'Bucket' => $this->bucket(),
            'Key' => $key,
        ]);

        return (string) $this->client()->createPresignedRequest($cmd, "+{$expiresSeconds} seconds")->getUri();
    }

    public function createMultipartUpload(string $objectKey, string $contentType): string
    {
        $this->ensureConfigured();
        $key = ltrim($objectKey, '/');

        $result = $this->client()->createMultipartUpload([
            'Bucket' => $this->bucket(),
            'Key' => $key,
            'ContentType' => $contentType,
        ]);

        $uploadId = (string) ($result['UploadId'] ?? '');
        if ($uploadId === '') {
            throw new StorageException('Backblaze B2 did not return an UploadId.');
        }

        return $uploadId;
    }

    /**
     * @return array<int, array{part_number: int, upload_url: string}>
     */
    public function createPresignedPartUrls(
        string $objectKey,
        string $uploadId,
        int $partCount,
        int $expiresSeconds = 7200,
    ): array {
        $this->ensureConfigured();
        $key = ltrim($objectKey, '/');
        $parts = [];

        for ($partNumber = 1; $partNumber <= $partCount; $partNumber++) {
            $cmd = $this->client()->getCommand('UploadPart', [
                'Bucket' => $this->bucket(),
                'Key' => $key,
                'UploadId' => $uploadId,
                'PartNumber' => $partNumber,
            ]);
            $parts[] = [
                'part_number' => $partNumber,
                'upload_url' => (string) $this->client()->createPresignedRequest($cmd, "+{$expiresSeconds} seconds")->getUri(),
            ];
        }

        return $parts;
    }

    /**
     * @param  array<int, array{part_number: int, etag: string}>  $parts
     */
    public function completeMultipartUpload(string $objectKey, string $uploadId, array $parts): void
    {
        $this->ensureConfigured();
        $key = ltrim($objectKey, '/');

        usort($parts, fn (array $a, array $b): int => $a['part_number'] <=> $b['part_number']);

        $formatted = array_map(fn (array $p): array => [
            'PartNumber' => (int) $p['part_number'],
            'ETag' => '"'.trim((string) $p['etag'], '"').'"',
        ], $parts);

        $this->client()->completeMultipartUpload([
            'Bucket' => $this->bucket(),
            'Key' => $key,
            'UploadId' => $uploadId,
            'MultipartUpload' => [
                'Parts' => $formatted,
            ],
        ]);
    }

    public function abortMultipartUpload(string $objectKey, string $uploadId): void
    {
        $this->ensureConfigured();
        $key = ltrim($objectKey, '/');

        try {
            $this->client()->abortMultipartUpload([
                'Bucket' => $this->bucket(),
                'Key' => $key,
                'UploadId' => $uploadId,
            ]);
        } catch (Throwable) {
            // Ignore already-completed or expired upload IDs.
        }
    }

    public function downloadFile(string $fileId, string $localPath): void
    {
        $this->ensureConfigured();
        $key = ltrim($fileId, '/');

        $dir = dirname($localPath);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $stream = Storage::disk('b2')->readStream($key);
        if ($stream === null || $stream === false) {
            throw new StorageException("Backblaze B2 download failed for {$key}");
        }

        $out = fopen($localPath, 'wb');
        if ($out === false) {
            fclose($stream);
            throw new StorageException("Unable to open local destination: {$localPath}");
        }

        try {
            stream_copy_to_stream($stream, $out);
        } finally {
            fclose($stream);
            fclose($out);
        }
    }

    public function uploadProcessedFile(string $localPath, string $storagePath, string $contentType): array
    {
        $this->ensureConfigured();
        if (! is_file($localPath)) {
            throw new StorageException("Local file not found for Backblaze B2 upload: {$localPath}");
        }

        $key = ltrim($storagePath, '/');
        $stream = fopen($localPath, 'rb');
        if ($stream === false) {
            throw new StorageException("Unable to open local file for Backblaze B2 upload: {$localPath}");
        }

        try {
            $ok = Storage::disk('b2')->put($key, $stream, [
                'visibility' => 'private',
                'ContentType' => $contentType,
            ]);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if (! $ok) {
            throw new StorageException("Backblaze B2 upload failed for {$key}.");
        }

        return [
            'provider_file_id' => $key,
            'size_bytes' => (int) filesize($localPath),
        ];
    }

    public function verifyFile(string $fileId, int $expectedSize): bool
    {
        // Backblaze B2 can take a brief moment after CompleteMultipartUpload before HeadObject sees the new object.
        $delaysMicros = [0, 400_000, 800_000, 1_500_000];
        foreach ($delaysMicros as $delay) {
            if ($delay > 0) {
                usleep($delay);
            }
            $meta = $this->getFileMetadata($fileId);
            if ($meta !== null) {
                return $expectedSize <= 0 || (int) $meta['size_bytes'] === $expectedSize;
            }
        }

        return false;
    }

    public function streamFile(string $fileId, ?string $rangeHeader = null): array
    {
        $this->ensureConfigured();
        $key = ltrim($fileId, '/');

        $params = [
            'Bucket' => $this->bucket(),
            'Key' => $key,
        ];
        if ($rangeHeader !== null && trim($rangeHeader) !== '') {
            $params['Range'] = trim($rangeHeader);
        }

        try {
            $result = $this->client()->getObject($params);
        } catch (Throwable $e) {
            throw new StorageException('Backblaze B2 stream failed: '.$e->getMessage(), 0, $e);
        }

        $status = (int) ($result['@metadata']['statusCode'] ?? ($rangeHeader ? 206 : 200));
        $headers = [
            'Content-Type' => (string) ($result['ContentType'] ?? 'video/mp4'),
        ];
        if (isset($result['ContentLength'])) {
            $headers['Content-Length'] = (string) $result['ContentLength'];
        }
        if (isset($result['ContentRange'])) {
            $headers['Content-Range'] = (string) $result['ContentRange'];
        }

        $body = $result['Body'];

        return [
            'status' => $status,
            'headers' => $headers,
            'stream' => function () use ($body): void {
                while (! $body->eof()) {
                    echo $body->read(131072);
                    flush();
                }
                $body->close();
            },
        ];
    }

    public function deleteFile(string $fileId): bool
    {
        $this->ensureConfigured();
        $key = ltrim($fileId, '/');

        try {
            return Storage::disk('b2')->delete($key);
        } catch (Throwable) {
            return false;
        }
    }

    private function client(): S3Client
    {
        if ($this->s3Client === null) {
            $this->s3Client = new S3Client([
                'version' => 'latest',
                'region' => $this->region(),
                'endpoint' => $this->endpoint(),
                'use_path_style_endpoint' => false,
                'credentials' => [
                    'key' => $this->keyId(),
                    'secret' => $this->applicationKey(),
                ],
            ]);
        }

        return $this->s3Client;
    }

    private function endpoint(): string
    {
        return rtrim((string) ($this->credentials['endpoint'] ?? config('filesystems.disks.b2.endpoint') ?? ''), '/');
    }

    private function bucket(): string
    {
        return (string) ($this->credentials['bucket'] ?? config('filesystems.disks.b2.bucket') ?? '');
    }

    private function region(): string
    {
        return (string) ($this->credentials['region'] ?? config('filesystems.disks.b2.region') ?? '');
    }

    private function keyId(): string
    {
        return (string) ($this->credentials['key_id'] ?? config('filesystems.disks.b2.key') ?? '');
    }

    private function applicationKey(): string
    {
        return (string) ($this->credentials['application_key'] ?? config('filesystems.disks.b2.secret') ?? '');
    }

    private function ensureConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new StorageException('Backblaze B2 storage is not fully configured.');
        }
    }
}
