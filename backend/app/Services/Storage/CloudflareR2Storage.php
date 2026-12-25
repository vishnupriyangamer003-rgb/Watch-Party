<?php

namespace App\Services\Storage;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Throwable;

class CloudflareR2Storage implements StorageProviderInterface
{
    private readonly Client $http;

    /**
     * @param  array<string, mixed>  $credentials
     */
    public function __construct(
        private readonly array $credentials = [],
        ?Client $httpClient = null,
    ) {
        $this->http = $httpClient ?? new Client([
            'timeout' => 30,
            'connect_timeout' => 10,
            'http_errors' => false,
        ]);
    }

    public function providerName(): string
    {
        return 'r2';
    }

    public function isConfigured(): bool
    {
        return $this->endpoint() !== ''
            && $this->bucket() !== ''
            && $this->accessKey() !== ''
            && $this->secretKey() !== '';
    }

    public function testConnection(): bool
    {
        $this->ensureConfigured();
        $resp = $this->signedRequest('GET', '', ['list-type' => '2', 'max-keys' => '1']);

        return $resp->getStatusCode() >= 200 && $resp->getStatusCode() < 300;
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
        $resp = $this->signedRequest('HEAD', $fileId);
        if ($resp->getStatusCode() !== 200) {
            return null;
        }

        return [
            'provider_file_id' => ltrim($fileId, '/'),
            'size_bytes' => (int) ($resp->getHeaderLine('Content-Length') ?: 0),
            'content_type' => $resp->getHeaderLine('Content-Type') ?: 'application/octet-stream',
        ];
    }

    public function initResumableUpload(string $storagePath, string $contentType, int $sizeBytes): string
    {
        $this->ensureConfigured();

        return $this->createPresignedUploadUrl($storagePath, $contentType, 900);
    }

    public function createPresignedUploadUrl(string $objectKey, string $contentType, int $expiresSeconds = 900): string
    {
        $this->ensureConfigured();

        return $this->presign('PUT', $objectKey, $expiresSeconds, $contentType);
    }

    public function createPresignedDownloadUrl(string $objectKey, int $expiresSeconds = 1800): string
    {
        $this->ensureConfigured();

        return $this->presign('GET', $objectKey, $expiresSeconds);
    }

    public function downloadFile(string $fileId, string $localPath): void
    {
        $this->ensureConfigured();
        $resp = $this->signedRequest('GET', $fileId);
        if ($resp->getStatusCode() < 200 || $resp->getStatusCode() >= 300) {
            throw new StorageException("R2 download failed ({$resp->getStatusCode()}) for {$fileId}");
        }

        $dir = dirname($localPath);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents($localPath, $resp->getBody()->getContents());
    }

    public function uploadProcessedFile(string $localPath, string $storagePath, string $contentType): array
    {
        $this->ensureConfigured();
        if (! is_file($localPath)) {
            throw new StorageException("Local file not found for R2 upload: {$localPath}");
        }

        $stream = fopen($localPath, 'rb');
        if ($stream === false) {
            throw new StorageException("Unable to open local file for R2 upload: {$localPath}");
        }

        try {
            $resp = $this->signedRequest('PUT', $storagePath, [], [
                'Content-Type' => $contentType,
            ], $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if ($resp->getStatusCode() < 200 || $resp->getStatusCode() >= 300) {
            throw new StorageException("R2 upload failed with HTTP {$resp->getStatusCode()}.");
        }

        return [
            'provider_file_id' => ltrim($storagePath, '/'),
            'size_bytes' => (int) filesize($localPath),
        ];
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
        $this->ensureConfigured();

        $headers = [];
        if ($rangeHeader !== null && trim($rangeHeader) !== '') {
            $headers['Range'] = trim($rangeHeader);
        }

        $resp = $this->signedRequest('GET', $fileId, [], $headers, null, true);
        $status = $resp->getStatusCode();

        if ($status !== 200 && $status !== 206) {
            throw new StorageException("R2 stream failed with HTTP {$status}.");
        }

        $outHeaders = [];
        foreach (['Content-Type', 'Content-Length', 'Content-Range'] as $name) {
            if ($resp->hasHeader($name)) {
                $outHeaders[$name] = $resp->getHeaderLine($name);
            }
        }
        if (empty($outHeaders['Content-Type'])) {
            $outHeaders['Content-Type'] = 'video/mp4';
        }

        $body = $resp->getBody();

        return [
            'status' => $status,
            'headers' => $outHeaders,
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
        $this->ensureConfigured();
        try {
            $resp = $this->signedRequest('DELETE', $fileId);

            return $resp->getStatusCode() >= 200 && $resp->getStatusCode() < 300;
        } catch (Throwable) {
            return false;
        }
    }

    private function endpoint(): string
    {
        $raw = (string) ($this->credentials['endpoint'] ?? config('filesystems.disks.s3.endpoint') ?? '');

        return rtrim($raw, '/');
    }

    private function bucket(): string
    {
        return (string) ($this->credentials['bucket'] ?? config('filesystems.disks.s3.bucket') ?? '');
    }

    private function region(): string
    {
        $r = (string) ($this->credentials['region'] ?? config('filesystems.disks.s3.region') ?? 'auto');

        return $r !== '' ? $r : 'auto';
    }

    private function accessKey(): string
    {
        return (string) ($this->credentials['access_key_id'] ?? config('filesystems.disks.s3.key') ?? '');
    }

    private function secretKey(): string
    {
        return (string) ($this->credentials['secret_access_key'] ?? config('filesystems.disks.s3.secret') ?? '');
    }

    private function ensureConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new StorageException('Cloudflare R2 credentials are not configured.');
        }
    }

    /**
     * @param  array<string, string>  $query
     * @param  array<string, string>  $extraHeaders
     * @param  mixed  $body
     */
    private function signedRequest(
        string $method,
        string $objectKey,
        array $query = [],
        array $extraHeaders = [],
        mixed $body = null,
        bool $stream = false,
    ): \Psr\Http\Message\ResponseInterface {
        $parsed = parse_url($this->endpoint());
        $host = $parsed['host'] ?? '';
        $scheme = $parsed['scheme'] ?? 'https';

        $canonicalUri = '/'.rawurlencode($this->bucket());
        $cleanKey = ltrim($objectKey, '/');
        if ($cleanKey !== '') {
            $segments = array_map('rawurlencode', explode('/', $cleanKey));
            $canonicalUri .= '/'.implode('/', $segments);
        }

        ksort($query);
        $canonicalQuery = http_build_query($query, '', '&', PHP_QUERY_RFC3986);

        $amzDate = gmdate('Ymd\THis\Z');
        $dateStamp = gmdate('Ymd');
        $payloadHash = 'UNSIGNED-PAYLOAD';

        $headers = array_merge([
            'host' => $host,
            'x-amz-date' => $amzDate,
            'x-amz-content-sha256' => $payloadHash,
        ], array_change_key_case($extraHeaders, CASE_LOWER));

        ksort($headers);
        $canonicalHeaders = '';
        $signedHeaderNames = [];
        foreach ($headers as $k => $v) {
            $canonicalHeaders .= $k.':'.trim((string) $v)."\n";
            $signedHeaderNames[] = $k;
        }
        $signedHeadersStr = implode(';', $signedHeaderNames);

        $canonicalRequest = implode("\n", [
            strtoupper($method),
            $canonicalUri,
            $canonicalQuery,
            $canonicalHeaders,
            $signedHeadersStr,
            $payloadHash,
        ]);

        $scope = "{$dateStamp}/{$this->region()}/s3/aws4_request";
        $stringToSign = implode("\n", [
            'AWS4-HMAC-SHA256',
            $amzDate,
            $scope,
            hash('sha256', $canonicalRequest),
        ]);

        $signingKey = $this->signingKey($dateStamp);
        $signature = hash_hmac('sha256', $stringToSign, $signingKey);

        $headers['authorization'] = "AWS4-HMAC-SHA256 Credential={$this->accessKey()}/{$scope}, SignedHeaders={$signedHeadersStr}, Signature={$signature}";

        $url = "{$scheme}://{$host}{$canonicalUri}".($canonicalQuery !== '' ? "?{$canonicalQuery}" : '');

        try {
            return $this->http->request($method, $url, [
                'headers' => $headers,
                'body' => $body,
                'stream' => $stream,
            ]);
        } catch (GuzzleException $e) {
            throw new StorageException('R2 request failed: '.$e->getMessage(), 0, $e);
        }
    }

    private function presign(string $method, string $objectKey, int $expiresSeconds, ?string $contentType = null): string
    {
        $parsed = parse_url($this->endpoint());
        $host = $parsed['host'] ?? '';
        $scheme = $parsed['scheme'] ?? 'https';

        $cleanKey = ltrim($objectKey, '/');
        $segments = array_map('rawurlencode', explode('/', $cleanKey));
        $canonicalUri = '/'.rawurlencode($this->bucket()).'/'.implode('/', $segments);

        $amzDate = gmdate('Ymd\THis\Z');
        $dateStamp = gmdate('Ymd');
        $scope = "{$dateStamp}/{$this->region()}/s3/aws4_request";

        $signedHeaders = 'host';
        $canonicalHeaders = "host:{$host}\n";
        if ($contentType !== null && $contentType !== '') {
            $signedHeaders = 'content-type;host';
            $canonicalHeaders = "content-type:{$contentType}\nhost:{$host}\n";
        }

        $query = [
            'X-Amz-Algorithm' => 'AWS4-HMAC-SHA256',
            'X-Amz-Credential' => "{$this->accessKey()}/{$scope}",
            'X-Amz-Date' => $amzDate,
            'X-Amz-Expires' => (string) max(60, $expiresSeconds),
            'X-Amz-SignedHeaders' => $signedHeaders,
        ];
        ksort($query);
        $canonicalQuery = http_build_query($query, '', '&', PHP_QUERY_RFC3986);

        $canonicalRequest = implode("\n", [
            strtoupper($method),
            $canonicalUri,
            $canonicalQuery,
            $canonicalHeaders,
            $signedHeaders,
            'UNSIGNED-PAYLOAD',
        ]);

        $stringToSign = implode("\n", [
            'AWS4-HMAC-SHA256',
            $amzDate,
            $scope,
            hash('sha256', $canonicalRequest),
        ]);

        $signature = hash_hmac('sha256', $stringToSign, $this->signingKey($dateStamp));

        return "{$scheme}://{$host}{$canonicalUri}?{$canonicalQuery}&X-Amz-Signature={$signature}";
    }

    private function signingKey(string $dateStamp): string
    {
        $kDate = hash_hmac('sha256', $dateStamp, 'AWS4'.$this->secretKey(), true);
        $kRegion = hash_hmac('sha256', $this->region(), $kDate, true);
        $kService = hash_hmac('sha256', 's3', $kRegion, true);

        return hash_hmac('sha256', 'aws4_request', $kService, true);
    }
}
