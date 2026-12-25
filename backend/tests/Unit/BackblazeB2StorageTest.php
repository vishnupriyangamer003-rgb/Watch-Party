<?php

namespace Tests\Unit;

use App\Services\Storage\BackblazeB2Storage;
use App\Services\Storage\StorageFactory;
use Tests\TestCase;

class BackblazeB2StorageTest extends TestCase
{
    public function test_b2_storage_configuration_and_presigned_urls(): void
    {
        $b2 = new BackblazeB2Storage([
            'key_id' => '0033485e10072760000000001',
            'application_key' => 'K003dummytestkeyforunitverification',
            'bucket' => 'watch-party-media-vichu',
            'region' => 'eu-central-003',
            'endpoint' => 'https://s3.eu-central-003.backblazeb2.com',
        ]);

        $this->assertSame('b2', $b2->providerName());
        $this->assertTrue($b2->isConfigured());

        $uploadUrl = $b2->createPresignedUploadUrl('WatchParty/originals/test.mp4', 'video/mp4', 7200);
        $this->assertStringContainsString('s3.eu-central-003.backblazeb2.com', $uploadUrl);
        $this->assertStringContainsString('X-Amz-Signature=', $uploadUrl);
        $this->assertStringContainsString('X-Amz-Expires=7200', $uploadUrl);

        $downloadUrl = $b2->createPresignedDownloadUrl('WatchParty/originals/test.mp4', 1800);
        $this->assertStringContainsString('s3.eu-central-003.backblazeb2.com', $downloadUrl);
        $this->assertStringContainsString('X-Amz-Signature=', $downloadUrl);

        $partUrls = $b2->createPresignedPartUrls('WatchParty/originals/test.mp4', 'upload-123', 3, 7200);
        $this->assertCount(3, $partUrls);
        $this->assertSame(1, $partUrls[0]['part_number']);
        $this->assertStringContainsString('partNumber=2', $partUrls[1]['upload_url']);
        $this->assertStringContainsString('uploadId=upload-123', $partUrls[2]['upload_url']);
    }

    public function test_storage_factory_resolves_b2_provider(): void
    {
        config([
            'filesystems.disks.b2.key' => '0033485e10072760000000001',
            'filesystems.disks.b2.secret' => 'K003dummytestkeyforunitverification',
            'filesystems.disks.b2.bucket' => 'watch-party-media-vichu',
            'filesystems.disks.b2.region' => 'eu-central-003',
            'filesystems.disks.b2.endpoint' => 'https://s3.eu-central-003.backblazeb2.com',
            'watchparty.storage_backend' => 'b2',
        ]);

        $factory = app(StorageFactory::class);
        $provider = $factory->activeProvider();

        $this->assertInstanceOf(BackblazeB2Storage::class, $provider);
        $this->assertSame('b2', $provider->providerName());
    }
}
