<?php

namespace Tests\Feature;

use App\Jobs\ProcessDeletionJob;
use App\Models\DeletionJob;
use App\Models\StorageFile;
use App\Models\User;
use App\Models\Video;
use App\Services\AuditService;
use App\Services\Storage\StorageFactory;
use App\Services\Storage\StorageProviderInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

class DeletionTest extends TestCase
{
    use RefreshDatabase;

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_video_deletion_returns_pending_then_verifies_via_job(): void
    {
        Queue::fake();

        $owner = User::factory()->create();
        $member = User::factory()->create();
        $ownerToken = $owner->createToken('t')->plainTextToken;
        $memberToken = $member->createToken('t')->plainTextToken;

        $room = $this->asToken($ownerToken)->postJson('/api/rooms', ['name' => 'Del Room'])->json('room');
        $roomId = $room['id'];
        $this->asToken($memberToken)->postJson('/api/rooms/join', ['invite_code' => $room['invite_code']])->assertStatus(200);

        $video = Video::create([
            'owner_id' => $owner->id,
            'room_id' => $roomId,
            'source_type' => 'upload',
            'title' => 'To Delete',
            'upload_status' => 'uploaded',
            'processing_status' => 'ready',
        ]);
        $file = StorageFile::create([
            'provider' => 'google_drive',
            'provider_file_id' => 'gd-del-1',
            'storage_path' => 'WatchParty/processed/del.mp4',
            'video_id' => $video->id,
            'role' => 'compressed',
            'content_type' => 'video/mp4',
            'size_bytes' => 500,
            'verification_state' => 'verified',
            'deletion_state' => 'none',
        ]);

        // Regular member cannot delete owner's video
        $this->asToken($memberToken)->deleteJson("/api/rooms/{$roomId}/videos/{$video->id}")
            ->assertStatus(403);

        // Owner requests deletion -> 202 deletion_pending (never premature verified)
        $resp = $this->asToken($ownerToken)->deleteJson("/api/rooms/{$roomId}/videos/{$video->id}")
            ->assertStatus(202)
            ->assertJsonPath('status', 'deletion_pending')
            ->assertJsonPath('deletion_job.status', 'pending');

        Queue::assertPushedOn('delete', ProcessDeletionJob::class);

        $jobId = $resp->json('deletion_job.id');
        $mockProvider = Mockery::mock(StorageProviderInterface::class);
        $mockProvider->shouldReceive('deleteFile')->once()->with('gd-del-1')->andReturn(true);
        $mockProvider->shouldReceive('getFileMetadata')->once()->with('gd-del-1')->andReturn(null);

        $mockFactory = Mockery::mock(StorageFactory::class);
        $mockFactory->shouldReceive('provider')->with('google_drive')->andReturn($mockProvider);

        (new ProcessDeletionJob($jobId))->handle($mockFactory, app(AuditService::class));

        $this->assertSame('verified', DeletionJob::find($jobId)->status);
        $this->assertSame('deleted', $file->fresh()->deletion_state);
    }

    public function test_partial_failure_retries_ownership_preservation_and_orphan_reconciliation(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $otherUser = User::factory()->create();
        $adminToken = $admin->createToken('t')->plainTextToken;

        $vAdmin = Video::create([
            'owner_id' => $admin->id,
            'source_type' => 'upload',
            'title' => 'Admin Video',
            'upload_status' => 'uploaded',
            'processing_status' => 'ready',
        ]);
        $fAdmin = StorageFile::create([
            'provider' => 'terabox',
            'provider_file_id' => 'tb-admin-1',
            'storage_path' => 'WatchParty/processed/a.mp4',
            'video_id' => $vAdmin->id,
            'role' => 'compressed',
            'content_type' => 'video/mp4',
            'size_bytes' => 100,
            'verification_state' => 'verified',
            'deletion_state' => 'none',
        ]);

        $vOther = Video::create([
            'owner_id' => $otherUser->id,
            'source_type' => 'upload',
            'title' => 'Other Video',
            'upload_status' => 'uploaded',
            'processing_status' => 'ready',
        ]);
        $fOther = StorageFile::create([
            'provider' => 'terabox',
            'provider_file_id' => 'tb-other-1',
            'storage_path' => 'WatchParty/processed/o.mp4',
            'video_id' => $vOther->id,
            'role' => 'compressed',
            'content_type' => 'video/mp4',
            'size_bytes' => 100,
            'verification_state' => 'verified',
            'deletion_state' => 'none',
        ]);

        // Account deletion for admin must ONLY delete admin's files, never otherUser's
        $job = DeletionJob::create([
            'target_type' => 'account',
            'target_id' => $admin->id,
            'status' => 'pending',
            'attempts' => 0,
            'max_attempts' => 2,
        ]);

        // Attempt 1 fails -> status returns to pending with next_retry_at
        $failFactory = Mockery::mock(StorageFactory::class);
        $failFactory->shouldReceive('provider')->andThrow(new \RuntimeException('Transient network error'));
        (new ProcessDeletionJob($job->id))->handle($failFactory, app(AuditService::class));

        $job->refresh();
        $this->assertSame('pending', $job->status);
        $this->assertNotNull($job->next_retry_at);
        $this->assertSame('failed', $fAdmin->fresh()->deletion_state);
        $this->assertSame('none', $fOther->fresh()->deletion_state);

        // Attempt 2 fails -> max_attempts exhausted -> failed
        (new ProcessDeletionJob($job->id))->handle($failFactory, app(AuditService::class));
        $this->assertSame('failed', $job->fresh()->status);

        // Admin sees failed job and triggers retry
        Queue::fake();
        $this->asToken($adminToken)->getJson('/api/admin/deletion-jobs?status=failed')
            ->assertStatus(200)
            ->assertJsonCount(1, 'deletion_jobs');

        $this->asToken($adminToken)->postJson("/api/admin/deletion-jobs/{$job->id}/retry")
            ->assertStatus(202);
        Queue::assertPushedOn('delete', ProcessDeletionJob::class);

        // Orphan reconciliation discovers soft-deleted video's untouched storage file
        $vOther->update(['deleted_at' => now()]);
        $this->artisan('watchparty:reconcile-orphans')->assertExitCode(0);
        $this->assertDatabaseHas('deletion_jobs', [
            'target_type' => 'storage_file',
            'target_id' => $fOther->id,
        ]);
    }
}
