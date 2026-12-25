<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_open_registration_creates_user_profile_and_token(): void
    {
        $response = $this->postJson('/api/accounts/register', [
            'username' => 'alex_watch',
            'email' => 'alex@example.com',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'display_name' => 'Alex',
        ]);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'token',
                'user' => [
                    'id',
                    'username',
                    'email',
                    'role',
                    'is_verified',
                    'is_active',
                    'is_online',
                    'profile' => ['display_name', 'bio', 'has_avatar'],
                ],
            ])
            ->assertJsonPath('user.username', 'alex_watch')
            ->assertJsonPath('user.email', 'alex@example.com')
            ->assertJsonPath('user.is_verified', true)
            ->assertJsonPath('user.profile.display_name', 'Alex');

        $this->assertDatabaseHas('users', ['username' => 'alex_watch', 'email' => 'alex@example.com']);
        $this->assertDatabaseHas('user_profiles', ['display_name' => 'Alex']);
    }

    public function test_duplicate_email_and_username_are_rejected(): void
    {
        User::factory()->create([
            'username' => 'taken_user',
            'email' => 'taken@example.com',
        ]);

        $dupEmail = $this->postJson('/api/accounts/register', [
            'username' => 'fresh_user',
            'email' => 'taken@example.com',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
        ]);
        $dupEmail->assertStatus(422)->assertJsonValidationErrors(['email']);

        $dupUsername = $this->postJson('/api/accounts/register', [
            'username' => 'taken_user',
            'email' => 'fresh@example.com',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
        ]);
        $dupUsername->assertStatus(422)->assertJsonValidationErrors(['username']);
    }

    public function test_login_logout_and_disabled_account_check(): void
    {
        $user = User::factory()->create([
            'email' => 'member@example.com',
            'password' => 'SecretPass123!',
            'is_active' => true,
        ]);
        UserProfile::create(['user_id' => $user->id, 'display_name' => 'Member']);

        $badLogin = $this->postJson('/api/accounts/login', [
            'email' => 'member@example.com',
            'password' => 'wrong-password',
        ]);
        $badLogin->assertStatus(401);

        $goodLogin = $this->postJson('/api/accounts/login', [
            'email' => 'member@example.com',
            'password' => 'SecretPass123!',
        ]);
        $goodLogin->assertStatus(200)->assertJsonStructure(['token', 'user']);
        $token = $goodLogin->json('token');

        $this->withToken($token)->getJson('/api/accounts/me')->assertStatus(200);

        $this->withToken($token)->postJson('/api/accounts/logout')->assertStatus(200);

        // Reset auth guard cache in test process before verifying revoked token.
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/accounts/me')->assertStatus(401);

        $user->update(['is_active' => false]);
        $this->postJson('/api/accounts/login', [
            'email' => 'member@example.com',
            'password' => 'SecretPass123!',
        ])->assertStatus(403);
    }

    public function test_password_forgot_and_reset_flow(): void
    {
        $user = User::factory()->create([
            'email' => 'reset@example.com',
            'password' => 'OldPassword123!',
        ]);

        // Generic 200 even for unknown emails (prevents enumeration)
        $this->postJson('/api/accounts/password/forgot', [
            'email' => 'nobody@example.com',
        ])->assertStatus(200);

        $token = Password::broker()->createToken($user);

        $this->postJson('/api/accounts/password/reset', [
            'email' => 'reset@example.com',
            'token' => 'invalid-token',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertStatus(422);

        $this->postJson('/api/accounts/password/reset', [
            'email' => 'reset@example.com',
            'token' => $token,
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertStatus(200);

        $this->postJson('/api/accounts/login', [
            'email' => 'reset@example.com',
            'password' => 'NewPassword123!',
        ])->assertStatus(200);
    }

    public function test_profile_update_avatar_upload_and_presence(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        UserProfile::create(['user_id' => $user->id, 'display_name' => 'Initial']);
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)->patchJson('/api/accounts/me', [
            'first_name' => 'Sam',
            'display_name' => 'Sammy',
            'bio' => 'Movie night host',
        ])->assertStatus(200)
            ->assertJsonPath('user.first_name', 'Sam')
            ->assertJsonPath('user.profile.display_name', 'Sammy')
            ->assertJsonPath('user.profile.bio', 'Movie night host');

        // Reject non-image upload
        $this->withToken($token)->post('/api/accounts/me/avatar', [
            'avatar' => UploadedFile::fake()->create('script.txt', 10, 'text/plain'),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        // Accept valid image upload (stored privately on local disk)
        $image = UploadedFile::fake()->image('avatar.png', 200, 200);
        $uploadResp = $this->withToken($token)->post('/api/accounts/me/avatar', [
            'avatar' => $image,
        ], ['Accept' => 'application/json']);

        $uploadResp->assertStatus(200)
            ->assertJsonPath('user.profile.has_avatar', true);

        $profile = $user->fresh('profile')->profile;
        Storage::disk('local')->assertExists($profile->avatar_path);

        // Private avatar endpoint requires authentication
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', '')->getJson("/api/accounts/avatar/{$user->id}")->assertStatus(401);
        $this->withToken($token)->get("/api/accounts/avatar/{$user->id}")->assertStatus(200);

        // Presence online -> offline
        $this->withToken($token)->postJson('/api/accounts/me/presence', ['status' => 'online'])
            ->assertStatus(200)
            ->assertJsonPath('is_online', true);

        $this->withToken($token)->postJson('/api/accounts/me/presence', ['status' => 'offline'])
            ->assertStatus(200)
            ->assertJsonPath('is_online', false);
    }

    public function test_fcm_token_registration_respects_feature_flag(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('t')->plainTextToken;

        config(['watchparty.fcm_enabled' => false]);
        $this->withToken($token)->postJson('/api/accounts/me/fcm-token', [
            'token' => 'device-fcm-token-123456',
        ])->assertStatus(200)->assertJsonPath('enabled', false);

        config(['watchparty.fcm_enabled' => true]);
        $this->withToken($token)->postJson('/api/accounts/me/fcm-token', [
            'token' => 'device-fcm-token-123456',
        ])->assertStatus(200)
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('tokens_count', 1);
    }

    public function test_quick_enter_creates_new_user_with_pin_and_logs_in_existing_user(): void
    {
        $createResp = $this->postJson('/api/accounts/quick-enter', [
            'username' => 'Vichu_Watch',
            'pin' => '2580',
        ]);

        $createResp->assertStatus(201)
            ->assertJsonPath('is_new', true)
            ->assertJsonPath('user.username', 'Vichu_Watch')
            ->assertJsonStructure(['token', 'user' => ['id', 'username', 'profile']]);

        // Case-insensitive existing username + matching PIN opens existing account
        $loginResp = $this->postJson('/api/accounts/quick-enter', [
            'username' => 'vichu_watch',
            'pin' => '2580',
        ]);

        $loginResp->assertStatus(200)
            ->assertJsonPath('is_new', false)
            ->assertJsonPath('user.username', 'Vichu_Watch');
    }

    public function test_quick_enter_wrong_pin_returns_409_with_suggestion_and_blocks_admins(): void
    {
        User::factory()->create([
            'username' => 'alex_pin',
            'email' => 'alex_pin@pin.watchparty.local',
            'password' => '1234',
            'role' => 'member',
        ]);

        $mismatch = $this->postJson('/api/accounts/quick-enter', [
            'username' => 'alex_pin',
            'pin' => '9999',
        ]);

        $mismatch->assertStatus(409)
            ->assertJsonPath('code', 'pin_mismatch')
            ->assertJsonPath('suggested_username', 'alex_pin_2');

        User::factory()->create([
            'username' => 'superadmin',
            'email' => 'superadmin@watchparty.local',
            'password' => 'Admin@12345',
            'role' => 'super_admin',
        ]);

        $adminAttempt = $this->postJson('/api/accounts/quick-enter', [
            'username' => 'superadmin',
            'pin' => '1234',
        ]);

        $adminAttempt->assertStatus(403);
    }
}
