<?php

namespace App\Services\Playback;

use App\Events\PlaybackStateUpdated;
use App\Models\User;
use App\Models\WatchRoom;
use App\Services\NotificationService;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

class PlaybackStateService
{
    public function __construct(
        private readonly ?NotificationService $notifications = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function getState(WatchRoom $room, ?int $nowMs = null): array
    {
        $nowMs ??= $this->nowMs();

        if ($room->scheduled_start_at !== null && $room->scheduled_video_id !== null && now()->greaterThanOrEqualTo($room->scheduled_start_at)) {
            $scheduledVideoId = (int) $room->scheduled_video_id;
            $updated = WatchRoom::where('id', $room->id)
                ->whereNotNull('scheduled_start_at')
                ->update([
                    'current_video_id' => $scheduledVideoId,
                    'scheduled_video_id' => null,
                    'scheduled_start_at' => null,
                ]);

            if ($updated > 0) {
                $room->refresh();
                $current = Cache::get($this->cacheKey($room->id));
                $version = is_array($current) ? ((int) ($current['version'] ?? 1) + 1) : 1;
                $next = [
                    'room_id' => $room->id,
                    'video_id' => $scheduledVideoId,
                    'youtube_id' => null,
                    'is_playing' => true,
                    'position_seconds' => 0.0,
                    'playback_rate' => is_array($current) ? (float) ($current['playback_rate'] ?? 1.0) : 1.0,
                    'rotation_degrees' => is_array($current) ? (int) ($current['rotation_degrees'] ?? 0) : 0,
                    'version' => $version,
                    'updated_by' => $room->owner_id,
                    'updated_at_ms' => $nowMs,
                ];
                Cache::forever($this->cacheKey($room->id), $next);
                $snapshot = $this->withComputedPosition($next, $nowMs, $room);
                event(new PlaybackStateUpdated($room->id, $snapshot));
                ($this->notifications ?? app(NotificationService::class))
                    ->notifyRoomStreamStarted($room, $scheduledVideoId, $room->owner_id);

                return $snapshot;
            }
            $room->refresh();
        }

        $state = Cache::get($this->cacheKey($room->id));

        if (! is_array($state)) {
            $state = $this->defaultState($room, $nowMs);
            Cache::forever($this->cacheKey($room->id), $state);
        }

        return $this->withComputedPosition($state, $nowMs, $room);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{conflict: bool, state: array<string, mixed>}
     */
    public function applyCommand(WatchRoom $room, User $actor, string $command, array $payload = [], ?int $nowMs = null): array
    {
        $nowMs ??= $this->nowMs();
        $current = Cache::get($this->cacheKey($room->id));

        if (! is_array($current)) {
            $current = $this->defaultState($room, $nowMs);
        }

        if (isset($payload['expected_version']) && (int) $payload['expected_version'] !== (int) $current['version']) {
            return [
                'conflict' => true,
                'state' => $this->withComputedPosition($current, $nowMs),
            ];
        }

        $computedPos = $this->computePosition($current, $nowMs);
        $next = $current;

        switch ($command) {
            case 'play':
                $next['position_seconds'] = isset($payload['position_seconds'])
                    ? max(0.0, (float) $payload['position_seconds'])
                    : $computedPos;
                $next['is_playing'] = true;
                break;

            case 'pause':
                $next['position_seconds'] = isset($payload['position_seconds'])
                    ? max(0.0, (float) $payload['position_seconds'])
                    : $computedPos;
                $next['is_playing'] = false;
                break;

            case 'seek':
                if (! isset($payload['position_seconds'])) {
                    throw new InvalidArgumentException('position_seconds is required for seek.');
                }
                $next['position_seconds'] = max(0.0, (float) $payload['position_seconds']);
                break;

            case 'set_rate':
                if (! isset($payload['playback_rate'])) {
                    throw new InvalidArgumentException('playback_rate is required for set_rate.');
                }
                $rate = (float) $payload['playback_rate'];
                $next['position_seconds'] = $computedPos;
                $next['playback_rate'] = max(0.5, min(2.0, $rate));
                break;

            case 'set_rotation':
                if (! isset($payload['rotation_degrees'])) {
                    throw new InvalidArgumentException('rotation_degrees is required for set_rotation.');
                }
                $deg = (int) $payload['rotation_degrees'];
                if (! in_array($deg, [0, 90, 180, 270], true)) {
                    throw new InvalidArgumentException('rotation_degrees must be 0, 90, 180, or 270.');
                }
                $next['position_seconds'] = $computedPos;
                $next['rotation_degrees'] = $deg;
                break;

            case 'change_video':
                $videoId = isset($payload['video_id']) ? (int) $payload['video_id'] : null;
                $next['video_id'] = $videoId;
                $next['youtube_id'] = isset($payload['youtube_id']) ? (string) $payload['youtube_id'] : null;
                $next['position_seconds'] = 0.0;
                $next['is_playing'] = (bool) ($payload['auto_play'] ?? false);
                $room->update([
                    'current_video_id' => $videoId,
                    'scheduled_video_id' => null,
                    'scheduled_start_at' => null,
                ]);
                break;

            default:
                throw new InvalidArgumentException("Unsupported playback command: {$command}");
        }

        $next['version'] = (int) $current['version'] + 1;
        $next['updated_by'] = $actor->id;
        $next['updated_at_ms'] = $nowMs;

        Cache::forever($this->cacheKey($room->id), $next);

        $snapshot = $this->withComputedPosition($next, $nowMs, $room);
        event(new PlaybackStateUpdated($room->id, $snapshot));

        return [
            'conflict' => false,
            'state' => $snapshot,
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    public function computePosition(array $state, int $nowMs): float
    {
        $base = (float) ($state['position_seconds'] ?? 0.0);

        if (empty($state['is_playing'])) {
            return round($base, 3);
        }

        $elapsedSeconds = max(0.0, ($nowMs - (int) ($state['updated_at_ms'] ?? $nowMs)) / 1000.0);
        $rate = (float) ($state['playback_rate'] ?? 1.0);

        return round($base + ($elapsedSeconds * $rate), 3);
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultState(WatchRoom $room, int $nowMs): array
    {
        return [
            'room_id' => $room->id,
            'video_id' => $room->current_video_id,
            'youtube_id' => null,
            'is_playing' => false,
            'position_seconds' => 0.0,
            'playback_rate' => 1.0,
            'rotation_degrees' => 0,
            'version' => 1,
            'updated_by' => $room->owner_id,
            'updated_at_ms' => $nowMs,
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function withComputedPosition(array $state, int $nowMs, ?WatchRoom $room = null): array
    {
        return array_merge($state, [
            'rotation_degrees' => (int) ($state['rotation_degrees'] ?? 0),
            'current_position_seconds' => $this->computePosition($state, $nowMs),
            'server_time_ms' => $nowMs,
            'scheduled_video_id' => $room?->scheduled_video_id,
            'scheduled_start_at' => $room?->scheduled_start_at?->toIso8601String(),
        ]);
    }

    private function cacheKey(int $roomId): string
    {
        return "watchparty:room:{$roomId}:playback";
    }

    private function nowMs(): int
    {
        return (int) floor(microtime(true) * 1000);
    }
}
