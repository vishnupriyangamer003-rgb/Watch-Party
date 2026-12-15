<?php

namespace App\Services\Storage;

interface StorageProviderInterface
{
    public function providerName(): string;

    public function isConfigured(): bool;

    /**
     * @return array{total_bytes: int|null, used_bytes: int|null, available_bytes: int|null}
     */
    public function getStorageUsage(): array;

    /**
     * @return array<string, mixed>|null
     */
    public function getFileMetadata(string $fileId): ?array;

    public function initResumableUpload(string $storagePath, string $contentType, int $sizeBytes): string;

    public function downloadFile(string $fileId, string $localPath): void;

    /**
     * @return array{provider_file_id: string, size_bytes: int}
     */
    public function uploadProcessedFile(string $localPath, string $storagePath, string $contentType): array;

    public function verifyFile(string $fileId, int $expectedSize): bool;

    public function deleteFile(string $fileId): bool;
}
