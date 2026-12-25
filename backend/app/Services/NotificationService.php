<?php

namespace App\Services;

use App\Events\NotificationCreated;
use App\Models\AppNotification;
use App\Models\User;
use App\Models\WatchRoom;

class NotificationService
{
    private const FORBIDDEN_PAYLOAD_KEYS = [
        'url',
        'video_url',
        'stream_url',
        'download_url',
        'token',
        'access_token',
        'refresh_token',
        'secret',
        'password',
        'credentials',
        'resumable_uri',
    ];

    /**
     * @param  array<string, mixed>  $payload
     */
    public function send(User $recipient, string $type, string $title, ?string $body = null, array $payload = []): AppNotification
    {
        $sanitizedPayload = $this->sanitizePayload($payload);

        $notification = AppNotification::create([
            'user_id' => $recipient->id,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'payload' => $sanitizedPayload === [] ? null : $sanitizedPayload,
            'is_read' => false,
            'created_at' => now(),
        ]);

        event(new NotificationCreated($recipient->id, [
            'id' => $notification->id,
            'type' => $notification->type,
            'title' => $notification->title,
            'body' => $notification->body,
            'payload' => $notification->payload,
            'is_read' => false,
            'created_at' => $notification->created_at?->toIso8601String(),
        ]));

        app(FirebaseMessagingService::class)->sendToUser(
            $recipient,
            $title,
            $body ?? '',
            $sanitizedPayload
        );

        return $notification;
    }

    /**
     * Notify all active room members that a stream has started.
     */
    public function notifyRoomStreamStarted(WatchRoom $room, int $videoId, ?int $excludeUserId = null): void
    {
        $members = $room->activeMembers()->with('user')->get();
        foreach ($members as $member) {
            $user = $member->user;
            if (! $user || ($excludeUserId !== null && $user->id === $excludeUserId)) {
                continue;
            }
            $this->send(
                $user,
                'stream_started',
                'Stream started',
                "{$room->name} is now playing — Tap to join",
                [
                    'room_id' => $room->id,
                    'video_id' => $videoId,
                ]
            );
        }
    }

    /**
     * Strip any forbidden keys (video URLs, tokens, credentials) recursively.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function sanitizePayload(array $payload): array
    {
        $clean = [];

        foreach ($payload as $key => $value) {
            $lowerKey = strtolower((string) $key);
            if (in_array($lowerKey, self::FORBIDDEN_PAYLOAD_KEYS, true)) {
                continue;
            }

            $clean[$key] = is_array($value) ? $this->sanitizePayload($value) : $value;
        }

        return $clean;
    }
}
