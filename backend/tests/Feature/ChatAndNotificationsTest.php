<?php

namespace Tests\Feature;

use App\Events\ChatMessageDeleted;
use App\Events\ChatMessageSent;
use App\Events\ChatReactionToggled;
use App\Events\NotificationCreated;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class ChatAndNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_chat_send_validation_reactions_and_moderation(): void
    {
        Event::fake([
            ChatMessageSent::class,
            ChatMessageDeleted::class,
            ChatReactionToggled::class,
        ]);

        $owner = User::factory()->create();
        $m1 = User::factory()->create();
        $m2 = User::factory()->create();
        $outsider = User::factory()->create();

        $ownerToken = $owner->createToken('t')->plainTextToken;
        $m1Token = $m1->createToken('t')->plainTextToken;
        $m2Token = $m2->createToken('t')->plainTextToken;
        $outsiderToken = $outsider->createToken('t')->plainTextToken;

        $room = $this->asToken($ownerToken)->postJson('/api/rooms', ['name' => 'Chat Room'])->json('room');
        $roomId = $room['id'];
        $this->asToken($m1Token)->postJson('/api/rooms/join', ['invite_code' => $room['invite_code']])->assertStatus(200);
        $this->asToken($m2Token)->postJson('/api/rooms/join', ['invite_code' => $room['invite_code']])->assertStatus(200);

        // Outsider cannot read or post chat
        $this->asToken($outsiderToken)->getJson("/api/rooms/{$roomId}/chat")->assertStatus(403);
        $this->asToken($outsiderToken)->postJson("/api/rooms/{$roomId}/chat", ['body' => 'hi'])->assertStatus(403);

        // Whitespace-only body rejected
        $this->asToken($m1Token)->postJson("/api/rooms/{$roomId}/chat", ['body' => '   '])->assertStatus(422);

        // Member sends message
        $sent = $this->asToken($m1Token)->postJson("/api/rooms/{$roomId}/chat", ['body' => 'Hello everyone!'])
            ->assertStatus(201)
            ->assertJsonPath('message.body', 'Hello everyone!');
        $msgId = $sent->json('message.id');

        // Toggle reaction add -> remove
        $this->asToken($m2Token)->postJson("/api/rooms/{$roomId}/chat/{$msgId}/reactions", ['emoji' => '🔥'])
            ->assertStatus(200)
            ->assertJsonPath('action', 'added');

        $this->asToken($m2Token)->postJson("/api/rooms/{$roomId}/chat/{$msgId}/reactions", ['emoji' => '🔥'])
            ->assertStatus(200)
            ->assertJsonPath('action', 'removed');

        // Other regular member cannot delete m1's message
        $this->asToken($m2Token)->deleteJson("/api/rooms/{$roomId}/chat/{$msgId}")->assertStatus(403);

        // Owner can soft-delete m1's message
        $this->asToken($ownerToken)->deleteJson("/api/rooms/{$roomId}/chat/{$msgId}")->assertStatus(200);

        // Cannot react to deleted message
        $this->asToken($m2Token)->postJson("/api/rooms/{$roomId}/chat/{$msgId}/reactions", ['emoji' => '👍'])
            ->assertStatus(422);

        // History hides deleted message body
        $this->asToken($m1Token)->getJson("/api/rooms/{$roomId}/chat")
            ->assertStatus(200)
            ->assertJsonPath('messages.0.is_deleted', true)
            ->assertJsonPath('messages.0.body', null);

        Event::assertDispatched(ChatMessageSent::class);
        Event::assertDispatched(ChatMessageDeleted::class);
        Event::assertDispatchedTimes(ChatReactionToggled::class, 2);
    }

    public function test_notifications_sanitization_and_read_endpoints(): void
    {
        Event::fake([NotificationCreated::class]);

        $alice = User::factory()->create();
        $bob = User::factory()->create();

        $aliceToken = $alice->createToken('t')->plainTextToken;
        $bobToken = $bob->createToken('t')->plainTextToken;

        $service = app(NotificationService::class);
        $notif = $service->send(
            $alice,
            'room_invite',
            'You were invited to a room',
            'Bob invited you to Movie Night',
            [
                'room_id' => 42,
                'video_url' => 'https://secret.example.com/private.mp4',
                'token' => 'leaked-token',
                'nested' => [
                    'credentials' => 'secret',
                    'safe_key' => 'ok',
                ],
            ]
        );

        // Forbidden keys stripped from payload
        $this->assertSame(['room_id' => 42, 'nested' => ['safe_key' => 'ok']], $notif->payload);

        $service->send($alice, 'friend_accepted', 'Friend request accepted');

        // Bob cannot mark Alice's notification read
        $this->asToken($bobToken)->postJson("/api/notifications/{$notif->id}/read")->assertStatus(403);

        // Alice sees 2 unread notifications
        $this->asToken($aliceToken)->getJson('/api/notifications?unread=1')
            ->assertStatus(200)
            ->assertJsonPath('unread_count', 2)
            ->assertJsonCount(2, 'notifications');

        // Mark one read
        $this->asToken($aliceToken)->postJson("/api/notifications/{$notif->id}/read")->assertStatus(200);
        $this->asToken($aliceToken)->getJson('/api/notifications')
            ->assertStatus(200)
            ->assertJsonPath('unread_count', 1);

        // Mark all read
        $this->asToken($aliceToken)->postJson('/api/notifications/read-all')->assertStatus(200);
        $this->asToken($aliceToken)->getJson('/api/notifications?unread=1')
            ->assertStatus(200)
            ->assertJsonPath('unread_count', 0)
            ->assertJsonCount(0, 'notifications');

        Event::assertDispatchedTimes(NotificationCreated::class, 2);
    }
}
