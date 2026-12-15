<?php

namespace Tests\Feature;

use App\Services\Storage\LocalStorage;
use App\Services\Storage\StorageFactory;
use Tests\TestCase;

class LocalStorageTest extends TestCase
{
    public function test_local_storage_upload_range_stream_and_delete(): void
    {
        $tmpRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wp_local_test_'.uniqid();
        config([
            'watchparty.storage_backend' => 'local',
            'watchparty.storage_local_root' => $tmpRoot,
        ]);

        $srcFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wp_src_'.uniqid().'.mp4';
        file_put_contents($srcFile, 'ABCDEFGHIJ');

        try {
            $provider = app(StorageFactory::class)->activeProvider();
            $this->assertInstanceOf(LocalStorage::class, $provider);
            $this->assertTrue($provider->isConfigured());

            $uploaded = $provider->uploadProcessedFile($srcFile, 'WatchParty/processed/test.mp4', 'video/mp4');
            $this->assertSame(10, $uploaded['size_bytes']);
            $this->assertTrue($provider->verifyFile('WatchParty/processed/test.mp4', 10));

            $rangeResp = $provider->streamFile('WatchParty/processed/test.mp4', 'bytes=2-5');
            $this->assertSame(206, $rangeResp['status']);
            $this->assertSame('bytes 2-5/10', $rangeResp['headers']['Content-Range']);

            ob_start();
            ($rangeResp['stream'])();
            $chunk = ob_get_clean();
            $this->assertSame('CDEF', $chunk);

            $this->assertTrue($provider->deleteFile('WatchParty/processed/test.mp4'));
            $this->assertNull($provider->getFileMetadata('WatchParty/processed/test.mp4'));
        } finally {
            @unlink($srcFile);
            if (is_dir($tmpRoot)) {
                @rmdir($tmpRoot.DIRECTORY_SEPARATOR.'WatchParty'.DIRECTORY_SEPARATOR.'processed');
                @rmdir($tmpRoot.DIRECTORY_SEPARATOR.'WatchParty');
                @rmdir($tmpRoot);
            }
        }
    }
}
