<?php

namespace App\Services;

use App\Events\NotificationCreated;
use App\Models\AppNotification;
use App\Models\User;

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

        return $notification;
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
