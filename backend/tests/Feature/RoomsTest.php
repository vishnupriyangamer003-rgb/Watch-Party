<?php

namespace Tests\Feature;

use App\Models\RoomInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RoomsTest extends TestCase
{
    use RefreshDatabase;

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_room_creation_password_unique_membership_and_capacity(): void
    {
        $owner = User::factory()->create();
        $m1 = User::factory()->create();
        $m2 = User::factory()->create();

        $ownerToken = $owner->createToken('t')->plainTextToken;
        $m1Token = $m1->createToken('t')->plainTextToken;
        $m2Token = $m2->createToken('t')->plainTextToken;

        $create = $this->asToken($ownerToken)->postJson('/api/rooms', [
            'name' => 'Friday Movie Night',
            'password' => 'secret123',
            'max_members' => 2,
        ]);

        $create->assertStatus(201)
            ->assertJsonPath('room.owner_id', $owner->id)
            ->assertJsonPath('room.has_password', true)
            ->assertJsonPath('room.max_members', 2)
            ->assertJsonPath('room.member_count', 1);

        $roomId = $create->json('room.id');
        $code = $create->json('room.invite_code');

        // Wrong password rejected
        $this->asToken($m1Token)->postJson('/api/rooms/join', [
            'invite_code' => $code,
            'password' => 'wrong',
        ])->assertStatus(403);

        // Correct password joins
        $this->asToken($m1Token)->postJson('/api/rooms/join', [
            'invite_code' => $code,
            'password' => 'secret123',
        ])->assertStatus(200)->assertJsonPath('already_member', false);

        // Joining again is idempotent (no duplicate membership)
        $this->asToken($m1Token)->postJson('/api/rooms/join', [
            'invite_code' => $code,
            'password' => 'secret123',
        ])->assertStatus(200)->assertJsonPath('already_member', true);

        $this->assertDatabaseCount('room_members', 2);

        // Third user blocked by capacity
        $this->asToken($m2Token)->postJson('/api/rooms/join', [
            'invite_code' => $code,
            'password' => 'secret123',
        ])->assertStatus(409);

        // Owner can view room details
        $this->asToken($ownerToken)->getJson("/api/rooms/{$roomId}")
            ->assertStatus(200)
            ->assertJsonPath('my_role', 'owner')
            ->assertJsonCount(2, 'members');
    }

    public function test_permission_matrix_owner_moderator_member_and_ban(): void
    {
        $owner = User::factory()->create();
        $mod = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();

        $ownerToken = $owner->createToken('t')->plainTextToken;
        $modToken = $mod->createToken('t')->plainTextToken;
        $memberToken = $member->createToken('t')->plainTextToken;
        $outsiderToken = $outsider->createToken('t')->plainTextToken;

        $room = $this->asToken($ownerToken)->postJson('/api/rooms', [
            'name' => 'Moderation Room',
            'max_members' => 10,
        ])->json('room');

        $roomId = $room['id'];
        $code = $room['invite_code'];

        $this->asToken($modToken)->postJson('/api/rooms/join', ['invite_code' => $code])->assertStatus(200);
        $this->asToken($memberToken)->postJson('/api/rooms/join', ['invite_code' => $code])->assertStatus(200);

        // Outsider cannot view room
        $this->asToken($outsiderToken)->getJson("/api/rooms/{$roomId}")->assertStatus(403);

        // Member cannot promote or kick or close
        $this->asToken($memberToken)->patchJson("/api/rooms/{$roomId}/members/{$mod->id}/role", ['role' => 'moderator'])
            ->assertStatus(403);
        $this->asToken($memberToken)->postJson("/api/rooms/{$roomId}/members/{$mod->id}/kick")->assertStatus(403);
        $this->asToken($memberToken)->postJson("/api/rooms/{$roomId}/close")->assertStatus(403);

        // Owner promotes mod
        $this->asToken($ownerToken)->patchJson("/api/rooms/{$roomId}/members/{$mod->id}/role", ['role' => 'moderator'])
            ->assertStatus(200);

        // Moderator cannot ban owner or close room
        $this->asToken($modToken)->postJson("/api/rooms/{$roomId}/members/{$owner->id}/ban")->assertStatus(403);
        $this->asToken($modToken)->postJson("/api/rooms/{$roomId}/close")->assertStatus(403);

        // Moderator can ban member
        $this->asToken($modToken)->postJson("/api/rooms/{$roomId}/members/{$member->id}/ban")->assertStatus(200);

        // Banned member cannot view or rejoin
        $this->asToken($memberToken)->getJson("/api/rooms/{$roomId}")->assertStatus(403);
        $this->asToken($memberToken)->postJson('/api/rooms/join', ['invite_code' => $code])->assertStatus(403);

        // Unban allows rejoin
        $this->asToken($ownerToken)->postJson("/api/rooms/{$roomId}/members/{$member->id}/unban")->assertStatus(200);
        $this->asToken($memberToken)->postJson('/api/rooms/join', ['invite_code' => $code])->assertStatus(200);

        // Owner can close and delete
        $this->asToken($ownerToken)->postJson("/api/rooms/{$roomId}/close")->assertStatus(200);
        $this->asToken($ownerToken)->deleteJson("/api/rooms/{$roomId}")->assertStatus(200);
        $this->assertDatabaseMissing('watch_rooms', ['id' => $roomId]);
    }

    public function test_room_invitations_accept_decline_revoke_and_expiry(): void
    {
        $owner = User::factory()->create();
        $invitee = User::factory()->create();
        $other = User::factory()->create();

        $ownerToken = $owner->createToken('t')->plainTextToken;
        $inviteeToken = $invitee->createToken('t')->plainTextToken;
        $otherToken = $other->createToken('t')->plainTextToken;

        $roomId = $this->asToken($ownerToken)->postJson('/api/rooms', ['name' => 'Invite Room'])
            ->json('room.id');

        // Create invitation for invitee
        $invResp = $this->asToken($ownerToken)->postJson("/api/rooms/{$roomId}/invitations", [
            'invitee_id' => $invitee->id,
            'expires_in_hours' => 12,
        ])->assertStatus(201);

        $token = $invResp->json('invitation.token');

        // Invitee sees it in /invitations/mine
        $this->asToken($inviteeToken)->getJson('/api/rooms/invitations/mine')
            ->assertStatus(200)
            ->assertJsonCount(1, 'invitations');

        // Other user cannot accept targeted invitation
        $this->asToken($otherToken)->postJson("/api/rooms/invitations/{$token}/accept")->assertStatus(403);

        // Invitee accepts
        $this->asToken($inviteeToken)->postJson("/api/rooms/invitations/{$token}/accept")
            ->assertStatus(200)
            ->assertJsonPath('room_id', $roomId);

        // Expired invitation returns 410
        $expired = RoomInvitation::create([
            'room_id' => $roomId,
            'inviter_id' => $owner->id,
            'invitee_id' => $other->id,
            'token' => Str::random(64),
            'status' => 'pending',
            'expires_at' => now()->subMinute(),
        ]);

        $this->asToken($otherToken)->postJson("/api/rooms/invitations/{$expired->token}/accept")
            ->assertStatus(410);
        $this->assertDatabaseHas('room_invitations', ['id' => $expired->id, 'status' => 'expired']);
    }
}
