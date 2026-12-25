<?php

namespace Tests\Feature;

use App\Events\PlaybackStateUpdated;
use App\Models\RoomMember;
use App\Models\User;
use App\Models\WatchRoom;
use App\Services\Playback\PlaybackStateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class PlaybackTest extends TestCase
{
    use RefreshDatabase;

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_version_monotonicity_commands_broadcast_and_stale_conflict(): void
    {
        Event::fake([PlaybackStateUpdated::class]);

        $owner = User::factory()->create();
        $ownerToken = $owner->createToken('t')->plainTextToken;

        $roomId = $this->asToken($ownerToken)->postJson('/api/rooms', ['name' => 'Sync Room'])
            ->json('room.id');

        // Initial state version 1
        $init = $this->asToken($ownerToken)->getJson("/api/rooms/{$roomId}/playback")
            ->assertStatus(200)
            ->assertJsonPath('playback.version', 1)
            ->assertJsonPath('playback.is_playing', false);

        // Change video to YouTube -> version 2
        $v2 = $this->asToken($ownerToken)->postJson("/api/rooms/{$roomId}/playback/command", [
            'command' => 'change_video',
            'youtube_id' => 'dQw4w9WgXcQ',
            'expected_version' => 1,
        ])->assertStatus(200)
            ->assertJsonPath('playback.version', 2)
            ->assertJsonPath('playback.youtube_id', 'dQw4w9WgXcQ');

        // Play -> version 3
        $this->asToken($ownerToken)->postJson("/api/rooms/{$roomId}/playback/command", [
            'command' => 'play',
            'position_seconds' => 12.5,
            'expected_version' => 2,
        ])->assertStatus(200)
            ->assertJsonPath('playback.version', 3)
            ->assertJsonPath('playback.is_playing', true)
            ->assertJsonPath('playback.position_seconds', 12.5);

        // Stale expected_version (1 instead of 3) returns 409 without overwriting
        $this->asToken($ownerToken)->postJson("/api/rooms/{$roomId}/playback/command", [
            'command' => 'pause',
            'expected_version' => 1,
        ])->assertStatus(409)
            ->assertJsonPath('playback.version', 3)
            ->assertJsonPath('playback.is_playing', true);

        // Seek & set_rate -> version 4 & 5
        $this->asToken($ownerToken)->postJson("/api/rooms/{$roomId}/playback/command", [
            'command' => 'seek',
            'position_seconds' => 45.0,
        ])->assertStatus(200)->assertJsonPath('playback.version', 4);

        $this->asToken($ownerToken)->postJson("/api/rooms/{$roomId}/playback/command", [
            'command' => 'set_rate',
            'playback_rate' => 1.5,
        ])->assertStatus(200)
            ->assertJsonPath('playback.version', 5)
            ->assertJsonPath('playback.playback_rate', 1.5);

        Event::assertDispatchedTimes(PlaybackStateUpdated::class, 4);
    }

    public function test_position_math_playing_vs_paused(): void
    {
        $service = app(PlaybackStateService::class);

        $pausedState = [
            'is_playing' => false,
            'position_seconds' => 30.0,
            'playback_rate' => 1.5,
            'updated_at_ms' => 1000000,
        ];
        $this->assertSame(30.0, $service->computePosition($pausedState, 1010000));

        $playingState = [
            'is_playing' => true,
            'position_seconds' => 30.0,
            'playback_rate' => 1.5,
            'updated_at_ms' => 1000000,
        ];
        // 10 seconds elapsed at 1.5x => +15.0s = 45.0s
        $this->assertSame(45.0, $service->computePosition($playingState, 1010000));
    }

    public function test_playback_authorization_and_heartbeat(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();

        $ownerToken = $owner->createToken('t')->plainTextToken;
        $memberToken = $member->createToken('t')->plainTextToken;
        $outsiderToken = $outsider->createToken('t')->plainTextToken;

        $room = $this->asToken($ownerToken)->postJson('/api/rooms', ['name' => 'Auth Playback'])->json('room');
        $roomId = $room['id'];
        $this->asToken($memberToken)->postJson('/api/rooms/join', ['invite_code' => $room['invite_code']])->assertStatus(200);

        // Outsider rejected from state, heartbeat, and commands
        $this->asToken($outsiderToken)->getJson("/api/rooms/{$roomId}/playback")->assertStatus(403);
        $this->asToken($outsiderToken)->postJson("/api/rooms/{$roomId}/playback/heartbeat")->assertStatus(403);
        $this->asToken($outsiderToken)->postJson("/api/rooms/{$roomId}/playback/command", ['command' => 'play'])->assertStatus(403);

        // Member can view state and send heartbeat, but cannot send commands
        $this->asToken($memberToken)->getJson("/api/rooms/{$roomId}/playback")->assertStatus(200);
        $this->asToken($memberToken)->postJson("/api/rooms/{$roomId}/playback/heartbeat")
            ->assertStatus(200)
            ->assertJsonStructure(['version', 'is_playing', 'playback_rate', 'current_position_seconds', 'server_time_ms']);
        $this->asToken($memberToken)->postJson("/api/rooms/{$roomId}/playback/command", ['command' => 'play'])->assertStatus(403);

        // Promote member to host -> can now control playback
        $this->asToken($ownerToken)->patchJson("/api/rooms/{$roomId}/members/{$member->id}/role", ['role' => 'host'])
            ->assertStatus(200);

        $this->asToken($memberToken)->postJson("/api/rooms/{$roomId}/playback/command", ['command' => 'play'])
            ->assertStatus(200)
            ->assertJsonPath('playback.is_playing', true);

        // Banned member loses access
        $this->asToken($ownerToken)->postJson("/api/rooms/{$roomId}/members/{$member->id}/ban")->assertStatus(200);
        $this->asToken($memberToken)->getJson("/api/rooms/{$roomId}/playback")->assertStatus(403);
    }

    public function test_admin_can_rotate_video_and_members_sync(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();

        $ownerToken = $owner->createToken('t')->plainTextToken;
        $memberToken = $member->createToken('t')->plainTextToken;

        $room = $this->asToken($ownerToken)->postJson('/api/rooms', ['name' => 'Rotate Room'])->json('room');
        $roomId = $room['id'];
        $this->asToken($memberToken)->postJson('/api/rooms/join', ['invite_code' => $room['invite_code']])->assertStatus(200);

        // Regular member cannot rotate
        $this->asToken($memberToken)->postJson("/api/rooms/{$roomId}/playback/command", [
            'command' => 'set_rotation',
            'rotation_degrees' => 90,
        ])->assertStatus(403);

        // Invalid rotation rejected
        $this->asToken($ownerToken)->postJson("/api/rooms/{$roomId}/playback/command", [
            'command' => 'set_rotation',
            'rotation_degrees' => 45,
        ])->assertStatus(422);

        // Admin rotates to 90 degrees -> member sees it in playback state
        $this->asToken($ownerToken)->postJson("/api/rooms/{$roomId}/playback/command", [
            'command' => 'set_rotation',
            'rotation_degrees' => 90,
        ])->assertStatus(200)
            ->assertJsonPath('playback.rotation_degrees', 90);

        $this->asToken($memberToken)->getJson("/api/rooms/{$roomId}/playback")
            ->assertStatus(200)
            ->assertJsonPath('playback.rotation_degrees', 90);
    }
}
