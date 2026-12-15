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

    public function deleteFile(string $fileId): bool;
}
