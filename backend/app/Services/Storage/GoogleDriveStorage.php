<?php

namespace App\Services\Storage;

use App\Models\StorageProviderSetting;
use App\Models\WatchRoom;
use Google\Client as GoogleClient;
use Google\Http\MediaFileUpload;
use Google\Service\Drive;
use Google\Service\Drive\DriveFile;
use Illuminate\Support\Str;
use Throwable;

class GoogleDriveStorage implements StorageProviderInterface
{
    /**
     * @param  array<string, mixed>  $credentials
     */
    public function __construct(
        private array $credentials = [],
    ) {}

    public function providerName(): string
    {
        return 'google_drive';
    }

    public function isConfigured(): bool
    {
        return ! empty($this->credentials['access_token'])
            || (! empty($this->credentials['client_id']) && ! empty($this->credentials['refresh_token']))
            || ! empty($this->credentials['refresh_token']);
    }

    public function getStorageUsage(): array
    {
        $drive = $this->drive();
        $about = $drive->about->get(['fields' => 'storageQuota']);
        $quota = $about->getStorageQuota();

        $total = $quota?->getLimit() !== null ? (int) $quota->getLimit() : null;
        $used = $quota?->getUsage() !== null ? (int) $quota->getUsage() : null;
        $available = ($total !== null && $used !== null) ? max(0, $total - $used) : null;

        return [
            'total_bytes' => $total,
            'used_bytes' => $used,
            'available_bytes' => $available,
        ];
    }

    public function getFileMetadata(string $fileId): ?array
    {
        $drive = $this->drive();
        try {
            $file = $drive->files->get($fileId, ['fields' => 'id,name,size,mimeType,trashed']);
            if ($file->getTrashed()) {
                return null;
            }

            return [
                'provider_file_id' => $file->getId(),
                'size_bytes' => (int) ($file->getSize() ?? 0),
                'content_type' => $file->getMimeType() ?: 'application/octet-stream',
            ];
        } catch (Throwable) {
            return null;
        }
    }

    public function initResumableUpload(string $storagePath, string $contentType, int $sizeBytes): string
    {
        $this->ensureConfigured();

        return 'gdrive://'.Str::uuid()->toString();
    }

    public function ensureRoomFolder(WatchRoom $room): string
    {
        if (! empty($room->drive_folder_id)) {
            return $room->drive_folder_id;
        }

        $drive = $this->drive();
        $rootParentId = $this->credentials['root_folder_id']
            ?? config('watchparty.google_root_folder_id');

        if (empty($rootParentId)) {
            $rootParentId = $this->findOrCreateFolder($drive, 'WatchParty', null);
        }

        $roomFolderName = trim($room->name) !== ''
            ? $room->name." (#{$room->id})"
            : "Room #{$room->id}";
        $folderId = $this->findOrCreateFolder($drive, $roomFolderName, $rootParentId);

        $room->update(['drive_folder_id' => $folderId]);

        return $folderId;
    }

    public function uploadProcessedFile(
        string $localPath,
        string $storagePath,
        string $contentType,
        ?string $parentFolderId = null,
    ): array {
        if (! is_file($localPath)) {
            throw new StorageException("Local file not found for upload: {$localPath}");
        }

        $client = $this->client();
        $drive = new Drive($client);

        $parentId = $parentFolderId
            ?? ($this->credentials['root_folder_id'] ?? config('watchparty.google_root_folder_id'));

        $fileMetadata = new DriveFile([
            'name' => basename($storagePath),
            ...(! empty($parentId) ? ['parents' => [$parentId]] : []),
        ]);

        $fileSize = (int) filesize($localPath);
        $chunkSizeBytes = 2 * 1024 * 1024; // 2 MiB chunks

        $client->setDefer(true);
        /** @var \Psr\Http\Message\RequestInterface $request */
        $request = $drive->files->create($fileMetadata, ['fields' => 'id,size']);

        $media = new MediaFileUpload(
            $client,
            $request,
            $contentType,
            null,
            true,
            $chunkSizeBytes
        );
        $media->setFileSize($fileSize);

        $status = false;
        $handle = fopen($localPath, 'rb');
        if ($handle === false) {
            $client->setDefer(false);
            throw new StorageException("Unable to open local file for Drive upload: {$localPath}");
        }

        try {
            while (! $status && ! feof($handle)) {
                $chunk = fread($handle, $chunkSizeBytes);
                if ($chunk === false) {
                    break;
                }
                $status = $media->nextChunk($chunk);
            }
        } finally {
            fclose($handle);
            $client->setDefer(false);
        }

        if (! $status instanceof DriveFile || empty($status->getId())) {
            throw new StorageException('Google Drive upload did not return a file ID.');
        }

        return [
            'provider_file_id' => $status->getId(),
            'size_bytes' => (int) ($status->getSize() ?? $fileSize),
        ];
    }

    public function downloadFile(string $fileId, string $localPath): void
    {
        $client = $this->client();
        $http = $client->authorize();
        $response = $http->request('GET', "https://www.googleapis.com/drive/v3/files/{$fileId}?alt=media");

        $dir = dirname($localPath);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents($localPath, $response->getBody()->getContents());
    }

    public function verifyFile(string $fileId, int $expectedSize): bool
    {
        $meta = $this->getFileMetadata($fileId);
        if ($meta === null) {
            return false;
        }

        return $expectedSize <= 0 || $meta['size_bytes'] === $expectedSize;
    }

    public function streamFile(string $fileId, ?string $rangeHeader = null): array
    {
        $client = $this->client();
        $http = $client->authorize();

        $options = ['stream' => true];
        if ($rangeHeader !== null && trim($rangeHeader) !== '') {
            $options['headers'] = ['Range' => trim($rangeHeader)];
        }

        $response = $http->request(
            'GET',
            "https://www.googleapis.com/drive/v3/files/{$fileId}?alt=media",
            $options
        );

        $headers = [];
        foreach (['Content-Type', 'Content-Length', 'Content-Range'] as $headerName) {
            if ($response->hasHeader($headerName)) {
                $headers[$headerName] = $response->getHeaderLine($headerName);
            }
        }
        if (empty($headers['Content-Type'])) {
            $headers['Content-Type'] = 'video/mp4';
        }

        $body = $response->getBody();

        return [
            'status' => $response->getStatusCode(),
            'headers' => $headers,
            'stream' => function () use ($body): void {
                while (! $body->eof()) {
                    echo $body->read(65536);
                    flush();
                }
                $body->close();
            },
        ];
    }

    public function deleteFile(string $fileId): bool
    {
        $drive = $this->drive();
        try {
            $drive->files->delete($fileId);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function findOrCreateFolder(Drive $drive, string $name, ?string $parentId): string
    {
        $escapedName = str_replace("'", "\\'", $name);
        $query = "mimeType = 'application/vnd.google-apps.folder' and name = '{$escapedName}' and trashed = false";
        if (! empty($parentId)) {
            $query .= " and '{$parentId}' in parents";
        }

        $existing = $drive->files->listFiles([
            'q' => $query,
            'fields' => 'files(id,name)',
            'pageSize' => 1,
        ]);

        $files = $existing->getFiles();
        if (! empty($files)) {
            return $files[0]->getId();
        }

        $folderMeta = new DriveFile([
            'name' => $name,
            'mimeType' => 'application/vnd.google-apps.folder',
            ...(! empty($parentId) ? ['parents' => [$parentId]] : []),
        ]);

        $created = $drive->files->create($folderMeta, ['fields' => 'id']);

        return $created->getId();
    }

    private function drive(): Drive
    {
        return new Drive($this->client());
    }

    private function client(): GoogleClient
    {
        $this->ensureConfigured();

        $client = new GoogleClient;
        $credentialsPath = (string) config('watchparty.google_credentials_path');
        if ($credentialsPath !== '' && is_file($credentialsPath)) {
            $client->setAuthConfig($credentialsPath);
        } elseif (! empty($this->credentials['client_id']) && ! empty($this->credentials['client_secret'])) {
            $client->setClientId((string) $this->credentials['client_id']);
            $client->setClientSecret((string) $this->credentials['client_secret']);
        }

        $client->addScope(Drive::DRIVE);
        $client->setAccessType('offline');

        $tokenPayload = [
            'access_token' => $this->credentials['access_token'] ?? '',
            'refresh_token' => $this->credentials['refresh_token'] ?? null,
            'expires_in' => $this->credentials['expires_in'] ?? 3600,
            'created' => $this->credentials['created'] ?? 0,
        ];

        $client->setAccessToken(array_filter($tokenPayload, static fn ($v) => $v !== null && $v !== ''));

        if ($client->isAccessTokenExpired()) {
            $refreshToken = $this->credentials['refresh_token'] ?? null;
            if (empty($refreshToken)) {
                throw new StorageException('Google Drive access token expired and no refresh token is stored.');
            }
            $newToken = $client->fetchAccessTokenWithRefreshToken($refreshToken);
            if (! empty($newToken['error'])) {
                throw new StorageException('Google Drive token refresh failed: '.($newToken['error_description'] ?? $newToken['error']));
            }
            $this->credentials = array_merge($this->credentials, $newToken, ['refresh_token' => $refreshToken]);
            $this->persistRefreshedCredentials();
        }

        return $client;
    }

    private function persistRefreshedCredentials(): void
    {
        $setting = StorageProviderSetting::where('provider', 'google_drive')->first();
        if ($setting) {
            $setting->setCredentials($this->credentials);
            $setting->save();
        }
    }

    private function ensureConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new StorageException('Google Drive credentials are not configured. Visit /google/connect to authorize.');
        }
    }
}
