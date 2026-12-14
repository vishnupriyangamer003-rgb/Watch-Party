<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_non_admin_is_rejected_from_admin_endpoints(): void
    {
        $member = User::factory()->create(['role' => 'member']);
        $token = $member->createToken('t')->plainTextToken;

        $this->asToken($token)->getJson('/api/admin/overview')->assertStatus(403);
        $this->asToken($token)->getJson('/api/admin/users')->assertStatus(403);
        $this->asToken($token)->getJson('/api/admin/rooms')->assertStatus(403);
        $this->asToken($token)->getJson('/api/admin/audit-logs')->assertStatus(403);
    }

    public function test_admin_overview_user_deactivation_room_close_and_audit_logs(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $member = User::factory()->create(['role' => 'member', 'is_active' => true]);

        $adminToken = $admin->createToken('t')->plainTextToken;
        $memberToken = $member->createToken('t')->plainTextToken;

        $roomId = $this->asToken($memberToken)->postJson('/api/rooms', ['name' => 'Member Room'])
            ->json('room.id');

        // Overview
        $this->asToken($adminToken)->getJson('/api/admin/overview')
            ->assertStatus(200)
            ->assertJsonPath('users.total', 2)
            ->assertJsonPath('rooms.active', 1)
            ->assertJsonPath('storage.status', 'awaiting_phase_2_gate');

        // Cannot deactivate self
        $this->asToken($adminToken)->patchJson("/api/admin/users/{$admin->id}/status", ['is_active' => false])
            ->assertStatus(422);

        // Deactivate member (revokes tokens + writes audit log)
        $this->asToken($adminToken)->patchJson("/api/admin/users/{$member->id}/status", ['is_active' => false])
            ->assertStatus(200)
            ->assertJsonPath('user.is_active', false);

        $this->asToken($memberToken)->getJson('/api/accounts/me')->assertStatus(401);

        // Admin closes room (writes audit log)
        $this->asToken($adminToken)->postJson("/api/admin/rooms/{$roomId}/close")->assertStatus(200);
        $this->assertDatabaseHas('watch_rooms', ['id' => $roomId, 'status' => 'closed']);

        // Audit logs recorded and filterable
        $this->asToken($adminToken)->getJson('/api/admin/audit-logs?action=user.deactivated')
            ->assertStatus(200)
            ->assertJsonCount(1, 'audit_logs')
            ->assertJsonPath('audit_logs.0.target_id', $member->id);

        $this->asToken($adminToken)->getJson('/api/admin/audit-logs?target_type=room')
            ->assertStatus(200)
            ->assertJsonCount(1, 'audit_logs')
            ->assertJsonPath('audit_logs.0.action', 'room.admin_closed');
    }

    public function test_audit_log_is_append_only(): void
    {
        $log = AuditLog::create([
            'action' => 'system.test',
            'target_type' => 'system',
            'created_at' => now(),
        ]);

        $this->expectException(LogicException::class);
        $log->update(['action' => 'tampered']);
    }
}
