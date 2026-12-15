<?php

namespace App\Services\Storage;

class GoogleDriveStorage implements StorageProviderInterface
{
    /**
     * @param  array<string, mixed>  $credentials
     */
    public function __construct(
        private readonly array $credentials = [],
    ) {}

    public function providerName(): string
    {
        return 'google_drive';
    }

    public function isConfigured(): bool
    {
        return ! empty($this->credentials['access_token'])
            || (! empty($this->credentials['client_id']) && ! empty($this->credentials['refresh_token']));
    }

    public function getStorageUsage(): array
    {
        $this->ensureConfigured();

        throw new StorageException('Google Drive live quota query requires connected OAuth tokens.');
    }

    public function getFileMetadata(string $fileId): ?array
    {
        $this->ensureConfigured();

        throw new StorageException('Google Drive live metadata lookup requires connected OAuth tokens.');
    }

    public function initResumableUpload(string $storagePath, string $contentType, int $sizeBytes): string
    {
        $this->ensureConfigured();

        throw new StorageException('Google Drive live resumable upload requires connected OAuth tokens.');
    }

    public function downloadFile(string $fileId, string $localPath): void
    {
        $this->ensureConfigured();

        throw new StorageException('Google Drive live download requires connected OAuth tokens.');
    }

    public function uploadProcessedFile(string $localPath, string $storagePath, string $contentType): array
    {
        $this->ensureConfigured();

        throw new StorageException('Google Drive live upload requires connected OAuth tokens.');
    }

    public function verifyFile(string $fileId, int $expectedSize): bool
    {
        $this->ensureConfigured();

        throw new StorageException('Google Drive live file verification requires connected OAuth tokens.');
    }

    public function streamFile(string $fileId, ?string $rangeHeader = null): array
    {
        $this->ensureConfigured();

        throw new StorageException('Google Drive live Range streaming requires connected OAuth tokens.');
    }

    public function deleteFile(string $fileId): bool
    {
        $this->ensureConfigured();

        throw new StorageException('Google Drive live deletion requires connected OAuth tokens.');
    }

    private function ensureConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new StorageException('Google Drive credentials are not configured.');
        }
    }
}
