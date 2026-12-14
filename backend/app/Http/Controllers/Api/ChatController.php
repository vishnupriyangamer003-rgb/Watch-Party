<?php

namespace App\Http\Controllers\Api;

use App\Events\ChatMessageDeleted;
use App\Events\ChatMessageSent;
use App\Events\ChatReactionToggled;
use App\Http\Controllers\Controller;
use App\Models\ChatMessage;
use App\Models\ChatReaction;
use App\Models\RoomMember;
use App\Models\User;
use App\Models\WatchRoom;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChatController extends Controller
{
    public function index(Request $request, WatchRoom $room): JsonResponse
    {
        if (! $this->activeMembership($room, $request->user())) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $messages = ChatMessage::with(['user.profile', 'reactions'])
            ->where('room_id', $room->id)
            ->orderByDesc('id')
            ->paginate(30);

        return response()->json([
            'messages' => collect($messages->items())->reverse()->values()->map(
                fn (ChatMessage $m) => $this->formatMessage($m)
            ),
            'meta' => [
                'current_page' => $messages->currentPage(),
                'last_page' => $messages->lastPage(),
                'total' => $messages->total(),
            ],
        ]);
    }

    public function store(Request $request, WatchRoom $room): JsonResponse
    {
        $user = $request->user();
        if (! $this->activeMembership($room, $user)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        if ($room->status !== 'active') {
            return response()->json(['message' => 'Room is closed.'], 410);
        }

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $body = trim($validated['body']);
        if ($body === '') {
            return response()->json(['message' => 'Message body cannot be empty.'], 422);
        }

        $message = ChatMessage::create([
            'room_id' => $room->id,
            'user_id' => $user->id,
            'body' => $body,
            'is_deleted' => false,
        ])->load(['user.profile', 'reactions']);

        $formatted = $this->formatMessage($message);
        event(new ChatMessageSent($room->id, $formatted));

        return response()->json([
            'message' => $formatted,
        ], 201);
    }

    public function destroy(Request $request, WatchRoom $room, ChatMessage $message): JsonResponse
    {
        $user = $request->user();
        $membership = $this->activeMembership($room, $user);

        if (! $membership || $message->room_id !== $room->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        if ($message->user_id !== $user->id && ! $membership->isStaff()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        if (! $message->is_deleted) {
            $message->update([
                'is_deleted' => true,
                'deleted_by' => $user->id,
                'deleted_at' => now(),
            ]);

            event(new ChatMessageDeleted($room->id, $message->id, $user->id));
        }

        return response()->json(['message' => 'Message deleted.']);
    }

    public function toggleReaction(Request $request, WatchRoom $room, ChatMessage $message): JsonResponse
    {
        $user = $request->user();
        if (! $this->activeMembership($room, $user) || $message->room_id !== $room->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        if ($message->is_deleted) {
            return response()->json(['message' => 'Cannot react to a deleted message.'], 422);
        }

        $validated = $request->validate([
            'emoji' => ['required', 'string', 'min:1', 'max:16'],
        ]);

        $emoji = trim($validated['emoji']);
        if ($emoji === '') {
            return response()->json(['message' => 'Emoji cannot be empty.'], 422);
        }

        $existing = ChatReaction::where('message_id', $message->id)
            ->where('user_id', $user->id)
            ->where('emoji', $emoji)
            ->first();

        if ($existing) {
            $existing->delete();
            $action = 'removed';
        } else {
            ChatReaction::create([
                'message_id' => $message->id,
                'user_id' => $user->id,
                'emoji' => $emoji,
            ]);
            $action = 'added';
        }

        event(new ChatReactionToggled($room->id, $message->id, $user->id, $emoji, $action));

        return response()->json([
            'action' => $action,
            'emoji' => $emoji,
            'message_id' => $message->id,
        ]);
    }

    private function activeMembership(WatchRoom $room, User $user): ?RoomMember
    {
        return RoomMember::where('room_id', $room->id)
            ->where('user_id', $user->id)
            ->where('is_banned', false)
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function formatMessage(ChatMessage $m): array
    {
        $reactionCounts = $m->reactions
            ->groupBy('emoji')
            ->map(fn ($group, $emoji) => [
                'emoji' => $emoji,
                'count' => $group->count(),
                'user_ids' => $group->pluck('user_id')->values()->all(),
            ])
            ->values()
            ->all();

        return [
            'id' => $m->id,
            'room_id' => $m->room_id,
            'user' => [
                'id' => $m->user->id,
                'username' => $m->user->username,
                'display_name' => $m->user->profile?->display_name,
            ],
            'body' => $m->is_deleted ? null : $m->body,
            'is_deleted' => (bool) $m->is_deleted,
            'reactions' => $m->is_deleted ? [] : $reactionCounts,
            'created_at' => $m->created_at?->toIso8601String(),
        ];
    }
}
