<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RoomInvitation;
use App\Models\RoomMember;
use App\Models\WatchRoom;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RoomInvitationController extends Controller
{
    public function store(Request $request, WatchRoom $room): JsonResponse
    {
        $actor = RoomMember::where('room_id', $room->id)
            ->where('user_id', $request->user()->id)
            ->where('is_banned', false)
            ->first();

        if (! $actor || ! $actor->isStaff()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        if ($room->status !== 'active') {
            return response()->json(['message' => 'Cannot invite to a closed room.'], 410);
        }

        $validated = $request->validate([
            'invitee_id' => ['nullable', 'integer', 'exists:users,id'],
            'expires_in_hours' => ['sometimes', 'integer', 'min:1', 'max:168'],
        ]);

        $hours = (int) ($validated['expires_in_hours'] ?? 24);
        $inviteeId = isset($validated['invitee_id']) ? (int) $validated['invitee_id'] : null;

        if ($inviteeId !== null) {
            $existingMember = RoomMember::where('room_id', $room->id)
                ->where('user_id', $inviteeId)
                ->first();

            if ($existingMember?->is_banned) {
                return response()->json(['message' => 'User is banned from this room.'], 403);
            }

            if ($existingMember) {
                return response()->json(['message' => 'User is already a room member.'], 409);
            }
        }

        $invitation = RoomInvitation::create([
            'room_id' => $room->id,
            'inviter_id' => $request->user()->id,
            'invitee_id' => $inviteeId,
            'token' => Str::random(64),
            'status' => 'pending',
            'expires_at' => now()->addHours($hours),
        ]);

        return response()->json([
            'invitation' => [
                'id' => $invitation->id,
                'room_id' => $invitation->room_id,
                'invitee_id' => $invitation->invitee_id,
                'token' => $invitation->token,
                'status' => $invitation->status,
                'expires_at' => $invitation->expires_at->toIso8601String(),
            ],
        ], 201);
    }

    public function mine(Request $request): JsonResponse
    {
        $invitations = RoomInvitation::with(['room', 'inviter'])
            ->where('invitee_id', $request->user()->id)
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->latest()
            ->get();

        return response()->json([
            'invitations' => $invitations->map(fn (RoomInvitation $inv) => [
                'id' => $inv->id,
                'token' => $inv->token,
                'status' => $inv->status,
                'expires_at' => $inv->expires_at->toIso8601String(),
                'room' => [
                    'id' => $inv->room->id,
                    'name' => $inv->room->name,
                    'status' => $inv->room->status,
                ],
                'inviter' => [
                    'id' => $inv->inviter->id,
                    'username' => $inv->inviter->username,
                ],
            ]),
        ]);
    }

    public function accept(Request $request, string $token): JsonResponse
    {
        $user = $request->user();
        $invitation = RoomInvitation::with('room')->where('token', $token)->first();

        if (! $invitation) {
            return response()->json(['message' => 'Invitation not found.'], 404);
        }

        if ($invitation->invitee_id !== null && $invitation->invitee_id !== $user->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        if ($invitation->status !== 'pending') {
            return response()->json(['message' => 'Invitation is no longer pending.'], 409);
        }

        if ($invitation->isExpired()) {
            $invitation->update(['status' => 'expired']);

            return response()->json(['message' => 'Invitation has expired.'], 410);
        }

        $room = $invitation->room;
        if ($room->status !== 'active') {
            return response()->json(['message' => 'Room is closed.'], 410);
        }

        $existing = RoomMember::where('room_id', $room->id)
            ->where('user_id', $user->id)
            ->first();

        if ($existing?->is_banned) {
            return response()->json(['message' => 'You are banned from this room.'], 403);
        }

        if (! $existing && $room->activeMembers()->count() >= $room->max_members) {
            return response()->json(['message' => 'Room is at full capacity.'], 409);
        }

        DB::transaction(function () use ($invitation, $room, $user, $existing): void {
            if (! $existing) {
                RoomMember::create([
                    'room_id' => $room->id,
                    'user_id' => $user->id,
                    'role' => 'member',
                    'is_banned' => false,
                    'joined_at' => now(),
                ]);
            }

            if ($invitation->invitee_id !== null) {
                $invitation->update(['status' => 'accepted']);
            }
        });

        return response()->json([
            'message' => 'Invitation accepted.',
            'room_id' => $room->id,
        ]);
    }

    public function decline(Request $request, string $token): JsonResponse
    {
        $invitation = RoomInvitation::where('token', $token)->first();

        if (! $invitation) {
            return response()->json(['message' => 'Invitation not found.'], 404);
        }

        if ($invitation->invitee_id !== $request->user()->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        if ($invitation->status !== 'pending') {
            return response()->json(['message' => 'Invitation is no longer pending.'], 409);
        }

        $invitation->update(['status' => 'declined']);

        return response()->json(['message' => 'Invitation declined.']);
    }

    public function revoke(Request $request, string $token): JsonResponse
    {
        $invitation = RoomInvitation::where('token', $token)->first();

        if (! $invitation) {
            return response()->json(['message' => 'Invitation not found.'], 404);
        }

        $actor = RoomMember::where('room_id', $invitation->room_id)
            ->where('user_id', $request->user()->id)
            ->where('is_banned', false)
            ->first();

        if (! $actor || ! $actor->isStaff()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        if ($invitation->status !== 'pending') {
            return response()->json(['message' => 'Invitation is no longer pending.'], 409);
        }

        $invitation->update(['status' => 'revoked']);

        return response()->json(['message' => 'Invitation revoked.']);
    }
}
