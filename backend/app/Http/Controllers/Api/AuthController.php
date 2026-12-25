<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'username' => ['required', 'string', 'min:3', 'max:150', 'regex:/^[A-Za-z0-9_.-]+$/', 'unique:users,username'],
            'email' => ['required', 'string', 'email', 'max:254', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::min(8)],
            'first_name' => ['nullable', 'string', 'max:150'],
            'last_name' => ['nullable', 'string', 'max:150'],
            'display_name' => ['nullable', 'string', 'max:100'],
        ]);

        $emailVerificationEnabled = (bool) config('watchparty.email_verification_enabled', false);

        $user = DB::transaction(function () use ($validated, $emailVerificationEnabled) {
            $user = User::create([
                'username' => $validated['username'],
                'email' => strtolower($validated['email']),
                'first_name' => $validated['first_name'] ?? null,
                'last_name' => $validated['last_name'] ?? null,
                'role' => 'member',
                'is_verified' => ! $emailVerificationEnabled,
                'is_active' => true,
                'last_seen_at' => now(),
                'email_verified_at' => $emailVerificationEnabled ? null : now(),
                'password' => $validated['password'],
            ]);

            UserProfile::create([
                'user_id' => $user->id,
                'display_name' => $validated['display_name'] ?? $user->username,
            ]);

            return $user->load('profile');
        });

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => new UserResource($user),
        ], 201);
    }

    public function quickEnter(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[\p{L}\p{N}_.-]+$/u'],
            'pin' => ['required', 'string', 'regex:/^\d{4}$/'],
        ]);

        $username = trim($validated['username']);
        $pin = $validated['pin'];

        $existing = User::whereRaw('LOWER(username) = ?', [strtolower($username)])->first();

        if ($existing) {
            if (in_array($existing->role, ['admin', 'super_admin'], true)) {
                return response()->json([
                    'message' => 'Admin accounts cannot use mobile PIN login.',
                ], 403);
            }

            if (! $existing->is_active) {
                return response()->json([
                    'message' => 'Account is disabled.',
                ], 403);
            }

            if (! Hash::check($pin, $existing->password)) {
                $suggestion = $this->suggestAvailableUsername($username);

                return response()->json([
                    'code' => 'pin_mismatch',
                    'message' => 'This username already exists, but the PIN is wrong.',
                    'suggested_username' => $suggestion,
                ], 409);
            }

            $existing->update(['last_seen_at' => now()]);
            $token = $existing->createToken('pin_auth')->plainTextToken;

            return response()->json([
                'token' => $token,
                'user' => new UserResource($existing->load('profile')),
                'is_new' => false,
            ]);
        }

        $user = DB::transaction(function () use ($username, $pin): User {
            $user = User::create([
                'username' => $username,
                'email' => strtolower($username).'@pin.watchparty.local',
                'role' => 'member',
                'is_verified' => true,
                'is_active' => true,
                'last_seen_at' => now(),
                'email_verified_at' => now(),
                'password' => $pin,
            ]);

            UserProfile::create([
                'user_id' => $user->id,
                'display_name' => $username,
            ]);

            return $user->load('profile');
        });

        $token = $user->createToken('pin_auth')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => new UserResource($user),
            'is_new' => true,
        ], 201);
    }

    private function suggestAvailableUsername(string $base): string
    {
        $cleanBase = substr($base, 0, 42);
        for ($i = 2; $i <= 99; $i++) {
            $candidate = "{$cleanBase}_{$i}";
            if (! User::whereRaw('LOWER(username) = ?', [strtolower($candidate)])->exists()) {
                return $candidate;
            }
        }

        return $cleanBase.'_'.random_int(100, 999);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $identifier = trim($validated['email']);
        $user = User::where('email', strtolower($identifier))
            ->orWhere('username', $identifier)
            ->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'message' => 'Invalid credentials.',
            ], 401);
        }

        if (! $user->is_active) {
            return response()->json([
                'message' => 'Account is disabled.',
            ], 403);
        }

        $user->forceFill(['last_seen_at' => now()])->save();
        $user->load('profile');

        $token = $user->createToken($validated['device_name'] ?? 'auth_token')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => new UserResource($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json([
            'message' => 'Logged out successfully.',
        ]);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
        ]);

        // Always return the same response to avoid leaking whether an email exists.
        Password::broker()->sendResetLink(['email' => strtolower($validated['email'])]);

        return response()->json([
            'message' => 'If an account exists for that email, a password reset link has been sent.',
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::min(8)],
        ]);

        $status = Password::broker()->reset(
            [
                'email' => strtolower($validated['email']),
                'password' => $validated['password'],
                'password_confirmation' => $request->input('password_confirmation'),
                'token' => $validated['token'],
            ],
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'must_change_password' => false,
                    'remember_token' => Str::random(60),
                ])->save();

                $user->tokens()->delete();
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json([
                'message' => __($status),
            ], 422);
        }

        return response()->json([
            'message' => 'Password has been reset successfully.',
        ]);
    }
}
