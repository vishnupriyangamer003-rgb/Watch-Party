<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\FirebaseMessagingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfileController extends Controller
{
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('profile');

        return response()->json([
            'user' => new UserResource($user),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'first_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'last_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'display_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:500'],
            'phone_whatsapp' => ['sometimes', 'nullable', 'string', 'max:20'],
        ]);

        $user = $request->user();

        $userFields = array_intersect_key($validated, array_flip(['first_name', 'last_name']));
        if ($userFields !== []) {
            $user->fill($userFields)->save();
        }

        $profileFields = array_intersect_key($validated, array_flip(['display_name', 'bio', 'phone_whatsapp']));
        if ($profileFields !== []) {
            $user->profile()->updateOrCreate(['user_id' => $user->id], $profileFields);
        }

        return response()->json([
            'user' => new UserResource($user->fresh('profile')),
        ]);
    }

    public function uploadAvatar(Request $request): JsonResponse
    {
        $request->validate([
            'avatar' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $user = $request->user();
        $profile = $user->profile()->firstOrCreate(['user_id' => $user->id]);

        $file = $request->file('avatar');
        $ext = $file->extension() ?: 'png';
        $path = sprintf('avatars/%d/%s.%s', $user->id, Str::uuid()->toString(), $ext);

        Storage::disk('local')->putFileAs(
            dirname($path),
            $file,
            basename($path)
        );

        if (! empty($profile->avatar_path) && Storage::disk('local')->exists($profile->avatar_path)) {
            Storage::disk('local')->delete($profile->avatar_path);
        }

        $profile->update(['avatar_path' => $path]);

        return response()->json([
            'user' => new UserResource($user->fresh('profile')),
        ]);
    }

    public function showAvatar(User $user): StreamedResponse|JsonResponse
    {
        $profile = $user->profile;

        if (! $profile || empty($profile->avatar_path) || ! Storage::disk('local')->exists($profile->avatar_path)) {
            return response()->json(['message' => 'Avatar not found.'], 404);
        }

        return Storage::disk('local')->response($profile->avatar_path);
    }

    public function updatePresence(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:online,offline'],
        ]);

        $user = $request->user();
        $user->forceFill([
            'last_seen_at' => $validated['status'] === 'online' ? now() : null,
        ])->save();

        return response()->json([
            'is_online' => $user->isOnline(),
            'last_seen_at' => $user->last_seen_at?->toIso8601String(),
        ]);
    }

    public function registerFcmToken(Request $request, FirebaseMessagingService $fcm): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'min:10', 'max:512'],
            'platform' => ['nullable', 'string', 'in:android,ios,web,windows'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        if (! config('watchparty.fcm_enabled', false)) {
            return response()->json([
                'enabled' => false,
                'message' => 'FCM push is disabled.',
            ]);
        }

        $user = $request->user();
        $fcm->registerToken(
            $user,
            $validated['token'],
            $validated['platform'] ?? 'android',
            $validated['device_name'] ?? null
        );

        $profile = $user->profile()->firstOrCreate(['user_id' => $user->id]);
        $tokens = $profile->fcm_tokens ?? [];
        if (! in_array($validated['token'], $tokens, true)) {
            $tokens[] = $validated['token'];
            $profile->update(['fcm_tokens' => $tokens]);
        }

        return response()->json([
            'enabled' => true,
            'tokens_count' => count($tokens),
        ]);
    }
}
