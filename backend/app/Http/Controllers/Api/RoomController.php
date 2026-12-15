<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RoomMember;
use App\Models\User;
use App\Models\WatchRoom;
use App\Services\Media\VideoRetentionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class RoomController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $rooms = WatchRoom::whereHas('members', function ($q) use ($userId): void {
            $q->where('user_id', $userId)->where('is_banned', false);
        })
            ->withCount('activeMembers')
            ->latest()
            ->get();

        return response()->json([
            'rooms' => $rooms->map(fn (WatchRoom $room) => $this->formatRoom($room)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $defaultMax = (int) config('watchparty.room_default_max_members', 10);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:150'],
            'is_private' => ['sometimes', 'boolean'],
            'password' => ['nullable', 'string', 'min:4', 'max:100'],
            'max_members' => ['sometimes', 'integer', 'min:2', 'max:100'],
        ]);

        $owner = $request->user();

        $room = DB::transaction(function () use ($validated, $owner, $defaultMax): WatchRoom {
            $room = WatchRoom::create([
                'owner_id' => $owner->id,
                'name' => $validated['name'],
                'invite_code' => WatchRoom::generateUniqueInviteCode(),
                'is_private' => $validated['is_private'] ?? true,
                'password_hash' => ! empty($validated['password']) ? Hash::make($validated['password']) : null,
                'max_members' => $validated['max_members'] ?? $defaultMax,
                'status' => 'active',
                'current_host_id' => $owner->id,
            ]);

            RoomMember::create([
                'room_id' => $room->id,
                'user_id' => $owner->id,
                'role' => 'owner',
                'is_banned' => false,
                'joined_at' => now(),
            ]);

            return $room->loadCount('activeMembers');
        });

        return response()->json([
            'room' => $this->formatRoom($room),
        ], 201);
    }

    public function show(Request $request, WatchRoom $room): JsonResponse
    {
        $membership = $this->activeMembership($room, $request->user());
        if (! $membership) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $room->load(['activeMembers.user.profile'])->loadCount('activeMembers');

        return response()->json([
            'room' => $this->formatRoom($room),
            'my_role' => $membership->role,
            'members' => $room->activeMembers->map(fn (RoomMember $m) => [
                'user_id' => $m->user_id,
                'username' => $m->user->username,
                'display_name' => $m->user->profile?->display_name,
                'role' => $m->role,
                'is_online' => $m->user->isOnline(),
                'joined_at' => $m->joined_at?->toIso8601String(),
            ]),
        ]);
    }

    public function join(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'invite_code' => ['required', 'string', 'max:12'],
            'password' => ['nullable', 'string'],
        ]);

        $user = $request->user();
        $room = WatchRoom::where('invite_code', strtoupper($validated['invite_code']))->first();

        if (! $room) {
            return response()->json(['message' => 'Room not found.'], 404);
        }

        if ($room->status !== 'active') {
            return response()->json(['message' => 'Room is closed.'], 410);
        }

        $existing = RoomMember::where('room_id', $room->id)
            ->where('user_id', $user->id)
            ->first();

        if ($existing?->is_banned) {
            return response()->json(['message' => 'You are banned from this room.'], 403);
        }

        if ($room->password_hash !== null) {
            if (empty($validated['password']) || ! Hash::check($validated['password'], $room->password_hash)) {
                return response()->json(['message' => 'Invalid room password.'], 403);
            }
        }

        if ($existing) {
            return response()->json([
                'room' => $this->formatRoom($room->loadCount('activeMembers')),
                'already_member' => true,
            ]);
        }

        if ($room->activeMembers()->count() >= $room->max_members) {
            return response()->json(['message' => 'Room is at full capacity.'], 409);
        }

        RoomMember::create([
            'room_id' => $room->id,
            'user_id' => $user->id,
            'role' => 'member',
            'is_banned' => false,
            'joined_at' => now(),
        ]);

        return response()->json([
            'room' => $this->formatRoom($room->loadCount('activeMembers')),
            'already_member' => false,
        ]);
    }

    public function leave(Request $request, WatchRoom $room): JsonResponse
    {
        $membership = $this->activeMembership($room, $request->user());
        if (! $membership) {
            return response()->json(['message' => 'Not a member of this room.'], 404);
        }

        if ($membership->role === 'owner') {
            return response()->json(['message' => 'Room owner cannot leave; close or delete the room instead.'], 422);
        }

        $membership->delete();

        return response()->json(['message' => 'Left room.']);
    }

    public function close(Request $request, WatchRoom $room): JsonResponse
    {
        if ($room->owner_id !== $request->user()->id) {
            return response()->json(['message' => 'Only the room owner can close the room.'], 403);
        }

        $room->update(['status' => 'closed']);
        app(VideoRetentionService::class)->pruneToCap(null, $request->user());

        return response()->json(['message' => 'Room closed.']);
    }

    public function destroy(Request $request, WatchRoom $room): JsonResponse
    {
        if ($room->owner_id !== $request->user()->id) {
            return response()->json(['message' => 'Only the room owner can delete the room.'], 403);
        }

        $room->delete();

        return response()->json(['message' => 'Room deleted.']);
    }

    public function kick(Request $request, WatchRoom $room, User $user): JsonResponse
    {
        $actor = $this->activeMembership($room, $request->user());
        $target = RoomMember::where('room_id', $room->id)->where('user_id', $user->id)->first();

        if (! $actor || ! $actor->isStaff()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        if (! $target) {
            return response()->json(['message' => 'Member not found.'], 404);
        }

        if (! $this->canModerateTarget($actor, $target)) {
            return response()->json(['message' => 'Cannot moderate a user with equal or higher role.'], 403);
        }

        $target->delete();

        return response()->json(['message' => 'Member kicked.']);
    }

    public function ban(Request $request, WatchRoom $room, User $user): JsonResponse
    {
        $actor = $this->activeMembership($room, $request->user());
        $target = RoomMember::where('room_id', $room->id)->where('user_id', $user->id)->first();

        if (! $actor || ! $actor->isStaff()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        if (! $target) {
            return response()->json(['message' => 'Member not found.'], 404);
        }

        if (! $this->canModerateTarget($actor, $target)) {
            return response()->json(['message' => 'Cannot ban a user with equal or higher role.'], 403);
        }

        $target->update(['is_banned' => true]);

        return response()->json(['message' => 'Member banned.']);
    }

    public function unban(Request $request, WatchRoom $room, User $user): JsonResponse
    {
        $actor = $this->activeMembership($room, $request->user());
        if (! $actor || ! $actor->isStaff()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $deleted = RoomMember::where('room_id', $room->id)
            ->where('user_id', $user->id)
            ->where('is_banned', true)
            ->delete();

        if ($deleted === 0) {
            return response()->json(['message' => 'Banned member not found.'], 404);
        }

        return response()->json(['message' => 'Member unbanned.']);
    }

    public function updateRole(Request $request, WatchRoom $room, User $user): JsonResponse
    {
        if ($room->owner_id !== $request->user()->id) {
            return response()->json(['message' => 'Only the room owner can change member roles.'], 403);
        }

        $validated = $request->validate([
            'role' => ['required', 'string', 'in:moderator,host,member'],
        ]);

        if ($user->id === $room->owner_id) {
            return response()->json(['message' => 'Cannot change the room owner role.'], 422);
        }

        $target = $this->activeMembership($room, $user);
        if (! $target) {
            return response()->json(['message' => 'Active member not found.'], 404);
        }

        $target->update(['role' => $validated['role']]);

        if ($validated['role'] === 'host') {
            $room->update(['current_host_id' => $user->id]);
        }

        return response()->json([
            'message' => 'Member role updated.',
            'role' => $target->role,
        ]);
    }

    private function activeMembership(WatchRoom $room, User $user): ?RoomMember
    {
        return RoomMember::where('room_id', $room->id)
            ->where('user_id', $user->id)
            ->where('is_banned', false)
            ->first();
    }

    private function canModerateTarget(RoomMember $actor, RoomMember $target): bool
    {
        if ($target->role === 'owner' || $actor->user_id === $target->user_id) {
            return false;
        }

        if ($actor->role === 'owner') {
            return true;
        }

        return $actor->role === 'moderator' && ! in_array($target->role, ['owner', 'moderator'], true);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatRoom(WatchRoom $room): array
    {
        return [
            'id' => $room->id,
            'owner_id' => $room->owner_id,
            'name' => $room->name,
            'invite_code' => $room->invite_code,
            'is_private' => (bool) $room->is_private,
            'has_password' => $room->password_hash !== null,
            'max_members' => $room->max_members,
            'member_count' => $room->active_members_count ?? $room->activeMembers()->count(),
            'status' => $room->status,
            'current_host_id' => $room->current_host_id,
            'created_at' => $room->created_at?->toIso8601String(),
        ];
    }
}
