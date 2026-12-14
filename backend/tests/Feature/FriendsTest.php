<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FriendsTest extends TestCase
{
    use RefreshDatabase;

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_friend_request_lifecycle_and_duplicate_prevention(): void
    {
        $alice = User::factory()->create(['username' => 'alice_w']);
        $bob = User::factory()->create(['username' => 'bob_w']);
        UserProfile::create(['user_id' => $alice->id, 'display_name' => 'Alice']);
        UserProfile::create(['user_id' => $bob->id, 'display_name' => 'Bob']);

        $aliceToken = $alice->createToken('t')->plainTextToken;
        $bobToken = $bob->createToken('t')->plainTextToken;

        // Self-request rejected
        $this->asToken($aliceToken)->postJson('/api/friends/requests', ['receiver_id' => $alice->id])
            ->assertStatus(422);

        // Send request
        $send = $this->asToken($aliceToken)->postJson('/api/friends/requests', ['receiver_id' => $bob->id]);
        $send->assertStatus(201);
        $requestId = $send->json('request.id');

        // Duplicate pending request blocked
        $this->asToken($aliceToken)->postJson('/api/friends/requests', ['receiver_id' => $bob->id])
            ->assertStatus(409);

        // Reverse pending request blocked
        $this->asToken($bobToken)->postJson('/api/friends/requests', ['receiver_id' => $alice->id])
            ->assertStatus(409);

        // Sender cannot accept own request
        $this->asToken($aliceToken)->postJson("/api/friends/requests/{$requestId}/accept")
            ->assertStatus(403);

        // Receiver accepts
        $this->asToken($bobToken)->postJson("/api/friends/requests/{$requestId}/accept")
            ->assertStatus(200);

        $this->assertDatabaseCount('friendships', 1);

        // Both see each other in friends list
        $this->asToken($aliceToken)->getJson('/api/friends')
            ->assertStatus(200)
            ->assertJsonCount(1, 'friends')
            ->assertJsonPath('friends.0.username', 'bob_w');

        // Duplicate request while already friends blocked
        $this->asToken($aliceToken)->postJson('/api/friends/requests', ['receiver_id' => $bob->id])
            ->assertStatus(409);

        // Unfriend
        $this->asToken($aliceToken)->deleteJson("/api/friends/{$bob->id}")->assertStatus(200);
        $this->assertDatabaseCount('friendships', 0);
    }

    public function test_reject_withdraw_and_re_request(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();

        $aliceToken = $alice->createToken('t')->plainTextToken;
        $bobToken = $bob->createToken('t')->plainTextToken;

        $req1 = $this->asToken($aliceToken)->postJson('/api/friends/requests', ['receiver_id' => $bob->id])
            ->assertStatus(201)->json('request.id');

        $this->asToken($aliceToken)->postJson("/api/friends/requests/{$req1}/withdraw")->assertStatus(200);

        $req2 = $this->asToken($aliceToken)->postJson('/api/friends/requests', ['receiver_id' => $bob->id])
            ->assertStatus(201)->json('request.id');

        $this->asToken($bobToken)->postJson("/api/friends/requests/{$req2}/reject")->assertStatus(200);
    }

    public function test_blocking_removes_friendship_blocks_requests_and_hides_from_search(): void
    {
        $alice = User::factory()->create(['username' => 'alice_search']);
        $bob = User::factory()->create(['username' => 'bob_search']);
        $charlie = User::factory()->create(['username' => 'charlie_search']);
        UserProfile::create(['user_id' => $bob->id, 'display_name' => 'Bobby']);
        UserProfile::create(['user_id' => $charlie->id, 'display_name' => 'Charlie']);

        $aliceToken = $alice->createToken('t')->plainTextToken;
        $bobToken = $bob->createToken('t')->plainTextToken;

        // Become friends first
        $reqId = $this->asToken($aliceToken)->postJson('/api/friends/requests', ['receiver_id' => $bob->id])
            ->json('request.id');
        $this->asToken($bobToken)->postJson("/api/friends/requests/{$reqId}/accept")->assertStatus(200);
        $this->assertDatabaseCount('friendships', 1);

        // Block Bob
        $this->asToken($aliceToken)->postJson('/api/friends/blocks', ['user_id' => $bob->id])->assertStatus(201);
        $this->assertDatabaseCount('friendships', 0);

        // Blocked user cannot send friend request
        $this->asToken($bobToken)->postJson('/api/friends/requests', ['receiver_id' => $alice->id])
            ->assertStatus(403);

        // Search excludes blocked user
        $this->asToken($aliceToken)->getJson('/api/users/search?q=search')
            ->assertStatus(200)
            ->assertJsonCount(1, 'users')
            ->assertJsonPath('users.0.username', 'charlie_search');

        // Unblock restores ability to search
        $this->asToken($aliceToken)->deleteJson("/api/friends/blocks/{$bob->id}")->assertStatus(200);
        $this->asToken($aliceToken)->getJson('/api/users/search?q=bob_search')
            ->assertStatus(200)
            ->assertJsonCount(1, 'users');
    }
}
