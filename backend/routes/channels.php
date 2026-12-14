<?php

use App\Models\RoomMember;
use App\Models\User;
use App\Models\WatchRoom;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('room.{roomId}', function (User $user, int $roomId): array|false {
    $room = WatchRoom::find($roomId);
    if (! $room || $room->status !== 'active') {
        return false;
    }

    $member = RoomMember::where('room_id', $roomId)
        ->where('user_id', $user->id)
        ->where('is_banned', false)
        ->first();

    if (! $member) {
        return false;
    }

    return [
        'id' => $user->id,
        'username' => $user->username,
        'role' => $member->role,
    ];
});

Broadcast::channel('user.{userId}', function (User $user, int $userId): bool {
    return $user->id === $userId;
});
