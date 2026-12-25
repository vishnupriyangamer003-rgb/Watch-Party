<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RoomMember;
use App\Models\User;
use App\Models\WatchRoom;
use App\Services\Playback\PlaybackStateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlaybackController extends Controller
{
    public function __construct(
        private readonly PlaybackStateService $playback,
    ) {}

    public function show(Request $request, WatchRoom $room): JsonResponse
    {
        if (! $this->activeMembership($room, $request->user())) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json([
            'playback' => $this->playback->getState($room),
        ]);
    }

    public function heartbeat(Request $request, WatchRoom $room): JsonResponse
    {
        if (! $this->activeMembership($room, $request->user())) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $state = $this->playback->getState($room);

        return response()->json([
            'version' => $state['version'],
            'video_id' => $state['video_id'],
            'is_playing' => $state['is_playing'],
            'playback_rate' => $state['playback_rate'],
            'current_position_seconds' => $state['current_position_seconds'],
            'server_time_ms' => $state['server_time_ms'],
            'scheduled_video_id' => $state['scheduled_video_id'] ?? null,
            'scheduled_start_at' => $state['scheduled_start_at'] ?? null,
        ]);
    }

    public function command(Request $request, WatchRoom $room): JsonResponse
    {
        $user = $request->user();
        $membership = $this->activeMembership($room, $user);

        if (! $membership) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        if ($room->status !== 'active') {
            return response()->json(['message' => 'Room is closed.'], 410);
        }

        if (! $this->canControlPlayback($room, $membership, $user)) {
            return response()->json(['message' => 'Only the room owner, host, or moderator can control playback.'], 403);
        }

        $validated = $request->validate([
            'command' => ['required', 'string', 'in:play,pause,seek,set_rate,change_video,set_rotation'],
            'position_seconds' => ['required_if:command,seek', 'nullable', 'numeric', 'min:0'],
            'playback_rate' => ['required_if:command,set_rate', 'nullable', 'numeric', 'min:0.5', 'max:2.0'],
            'rotation_degrees' => ['required_if:command,set_rotation', 'nullable', 'integer', 'in:0,90,180,270'],
            'video_id' => ['nullable', 'integer'],
            'youtube_id' => ['nullable', 'string', 'max:32', 'regex:/^[A-Za-z0-9_-]{6,32}$/'],
            'auto_play' => ['nullable', 'boolean'],
            'expected_version' => ['nullable', 'integer', 'min:1'],
        ]);

        if ($validated['command'] === 'change_video' && empty($validated['video_id']) && empty($validated['youtube_id'])) {
            return response()->json(['message' => 'Either video_id or youtube_id is required for change_video.'], 422);
        }

        $result = $this->playback->applyCommand(
            $room,
            $user,
            $validated['command'],
            $validated,
        );

        if ($result['conflict']) {
            return response()->json([
                'message' => 'Stale playback state version.',
                'playback' => $result['state'],
            ], 409);
        }

        return response()->json([
            'playback' => $result['state'],
        ]);
    }

    private function activeMembership(WatchRoom $room, User $user): ?RoomMember
    {
        return RoomMember::where('room_id', $room->id)
            ->where('user_id', $user->id)
            ->where('is_banned', false)
            ->first();
    }

    private function canControlPlayback(WatchRoom $room, RoomMember $membership, User $user): bool
    {
        if (in_array($membership->role, ['owner', 'host', 'moderator'], true)) {
            return true;
        }

        return $room->current_host_id === $user->id;
    }
}
