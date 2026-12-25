<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\BlockedUser;
use App\Models\FriendRequest;
use App\Models\Friendship;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FriendController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $friendIds = Friendship::where('user_a_id', $userId)
            ->pluck('user_b_id')
            ->merge(
                Friendship::where('user_b_id', $userId)->pluck('user_a_id')
            )
            ->unique()
            ->values();

        $friends = User::with('profile')
            ->whereIn('id', $friendIds)
            ->where('is_active', true)
            ->orderBy('username')
            ->get();

        return response()->json([
            'friends' => UserResource::collection($friends),
        ]);
    }

    public function requests(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $incoming = FriendRequest::with('sender.profile')
            ->where('receiver_id', $userId)
            ->where('status', 'pending')
            ->latest()
            ->get();

        $outgoing = FriendRequest::with('receiver.profile')
            ->where('sender_id', $userId)
            ->where('status', 'pending')
            ->latest()
            ->get();

        return response()->json([
            'incoming' => $incoming->map(fn (FriendRequest $req) => [
                'id' => $req->id,
                'status' => $req->status,
                'created_at' => $req->created_at?->toIso8601String(),
                'sender' => new UserResource($req->sender),
            ]),
            'outgoing' => $outgoing->map(fn (FriendRequest $req) => [
                'id' => $req->id,
                'status' => $req->status,
                'created_at' => $req->created_at?->toIso8601String(),
                'receiver' => new UserResource($req->receiver),
            ]),
        ]);
    }

    public function sendRequest(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'receiver_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $sender = $request->user();
        $receiverId = (int) $validated['receiver_id'];

        if ($sender->id === $receiverId) {
            return response()->json(['message' => 'Cannot send a friend request to yourself.'], 422);
        }

        $receiver = User::where('id', $receiverId)->where('is_active', true)->first();
        if (! $receiver) {
            return response()->json(['message' => 'User not found.'], 404);
        }

        if (BlockedUser::isBlockedEitherWay($sender->id, $receiverId)) {
            return response()->json(['message' => 'Cannot send friend request to this user.'], 403);
        }

        if (Friendship::areFriends($sender->id, $receiverId)) {
            return response()->json(['message' => 'You are already friends.'], 409);
        }

        $duplicate = FriendRequest::where('sender_id', $sender->id)
            ->where('receiver_id', $receiverId)
            ->where('status', 'pending')
            ->exists();

        if ($duplicate) {
            return response()->json(['message' => 'Friend request already sent.'], 409);
        }

        $reversePending = FriendRequest::where('sender_id', $receiverId)
            ->where('receiver_id', $sender->id)
            ->where('status', 'pending')
            ->exists();

        if ($reversePending) {
            return response()->json(['message' => 'This user has already sent you a friend request.'], 409);
        }

        $friendRequest = FriendRequest::create([
            'sender_id' => $sender->id,
            'receiver_id' => $receiverId,
            'status' => 'pending',
        ]);

        return response()->json([
            'request' => [
                'id' => $friendRequest->id,
                'sender_id' => $friendRequest->sender_id,
                'receiver_id' => $friendRequest->receiver_id,
                'status' => $friendRequest->status,
            ],
        ], 201);
    }

    public function accept(Request $request, FriendRequest $friendRequest): JsonResponse
    {
        $user = $request->user();

        if ($friendRequest->receiver_id !== $user->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        if ($friendRequest->status !== 'pending') {
            return response()->json(['message' => 'Friend request is no longer pending.'], 409);
        }

        if (BlockedUser::isBlockedEitherWay($friendRequest->sender_id, $friendRequest->receiver_id)) {
            return response()->json(['message' => 'Cannot accept request while blocked.'], 403);
        }

        DB::transaction(function () use ($friendRequest): void {
            $friendRequest->update(['status' => 'accepted']);
            [$a, $b] = Friendship::orderedPair($friendRequest->sender_id, $friendRequest->receiver_id);
            Friendship::firstOrCreate([
                'user_a_id' => $a,
                'user_b_id' => $b,
            ]);
        });

        return response()->json(['message' => 'Friend request accepted.']);
    }

    public function reject(Request $request, FriendRequest $friendRequest): JsonResponse
    {
        if ($friendRequest->receiver_id !== $request->user()->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        if ($friendRequest->status !== 'pending') {
            return response()->json(['message' => 'Friend request is no longer pending.'], 409);
        }

        $friendRequest->update(['status' => 'rejected']);

        return response()->json(['message' => 'Friend request rejected.']);
    }

    public function withdraw(Request $request, FriendRequest $friendRequest): JsonResponse
    {
        if ($friendRequest->sender_id !== $request->user()->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        if ($friendRequest->status !== 'pending') {
            return response()->json(['message' => 'Friend request is no longer pending.'], 409);
        }

        $friendRequest->update(['status' => 'withdrawn']);

        return response()->json(['message' => 'Friend request withdrawn.']);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        [$a, $b] = Friendship::orderedPair($request->user()->id, $user->id);

        $deleted = Friendship::where('user_a_id', $a)->where('user_b_id', $b)->delete();

        if ($deleted === 0) {
            return response()->json(['message' => 'Friendship not found.'], 404);
        }

        return response()->json(['message' => 'Friend removed.']);
    }

    public function blocks(Request $request): JsonResponse
    {
        $blocked = BlockedUser::with('blocked.profile')
            ->where('blocker_id', $request->user()->id)
            ->get()
            ->pluck('blocked')
            ->filter();

        return response()->json([
            'blocked_users' => UserResource::collection($blocked->values()),
        ]);
    }

    public function block(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $blockerId = $request->user()->id;
        $blockedId = (int) $validated['user_id'];

        if ($blockerId === $blockedId) {
            return response()->json(['message' => 'Cannot block yourself.'], 422);
        }

        DB::transaction(function () use ($blockerId, $blockedId): void {
            BlockedUser::firstOrCreate([
                'blocker_id' => $blockerId,
                'blocked_id' => $blockedId,
            ]);

            [$a, $b] = Friendship::orderedPair($blockerId, $blockedId);
            Friendship::where('user_a_id', $a)->where('user_b_id', $b)->delete();

            FriendRequest::where('status', 'pending')
                ->where(function ($q) use ($blockerId, $blockedId): void {
                    $q->where(function ($q2) use ($blockerId, $blockedId): void {
                        $q2->where('sender_id', $blockerId)->where('receiver_id', $blockedId);
                    })->orWhere(function ($q2) use ($blockerId, $blockedId): void {
                        $q2->where('sender_id', $blockedId)->where('receiver_id', $blockerId);
                    });
                })
                ->update(['status' => 'withdrawn']);
        });

        return response()->json(['message' => 'User blocked.'], 201);
    }

    public function unblock(Request $request, User $user): JsonResponse
    {
        $deleted = BlockedUser::where('blocker_id', $request->user()->id)
            ->where('blocked_id', $user->id)
            ->delete();

        if ($deleted === 0) {
            return response()->json(['message' => 'Block record not found.'], 404);
        }

        return response()->json(['message' => 'User unblocked.']);
    }

    public function searchUsers(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:100'],
        ]);

        $authId = $request->user()->id;
        $term = $validated['q'];

        $blockedIds = BlockedUser::where('blocker_id', $authId)->pluck('blocked_id')
            ->merge(BlockedUser::where('blocked_id', $authId)->pluck('blocker_id'))
            ->push($authId)
            ->unique()
            ->values();

        $users = User::with('profile')
            ->where('is_active', true)
            ->whereNotIn('id', $blockedIds)
            ->where(function ($q) use ($term): void {
                $pattern = '%'.strtolower($term).'%';
                $q->whereRaw('LOWER(username) LIKE ?', [$pattern])
                    ->orWhereHas('profile', function ($pq) use ($pattern): void {
                        $pq->whereRaw('LOWER(display_name) LIKE ?', [$pattern]);
                    });
            })
            ->limit(20)
            ->get();

        return response()->json([
            'users' => UserResource::collection($users),
        ]);
    }
}
