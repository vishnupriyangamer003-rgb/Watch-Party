<?php

namespace App\Services\Playback;

use App\Events\PlaybackStateUpdated;
use App\Models\User;
use App\Models\WatchRoom;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

class PlaybackStateService
{
    /**
     * @return array<string, mixed>
     */
    public function getState(WatchRoom $room, ?int $nowMs = null): array
    {
        $nowMs ??= $this->nowMs();
        $state = Cache::get($this->cacheKey($room->id));

        if (! is_array($state)) {
            $state = $this->defaultState($room, $nowMs);
            Cache::forever($this->cacheKey($room->id), $state);
        }

        return $this->withComputedPosition($state, $nowMs);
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

            case 'change_video':
                $next['video_id'] = isset($payload['video_id']) ? (int) $payload['video_id'] : null;
                $next['youtube_id'] = isset($payload['youtube_id']) ? (string) $payload['youtube_id'] : null;
                $next['position_seconds'] = 0.0;
                $next['is_playing'] = false;
                break;

            default:
                throw new InvalidArgumentException("Unsupported playback command: {$command}");
        }

        $next['version'] = (int) $current['version'] + 1;
        $next['updated_by'] = $actor->id;
        $next['updated_at_ms'] = $nowMs;

        Cache::forever($this->cacheKey($room->id), $next);

        $snapshot = $this->withComputedPosition($next, $nowMs);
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
            'version' => 1,
            'updated_by' => $room->owner_id,
            'updated_at_ms' => $nowMs,
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function withComputedPosition(array $state, int $nowMs): array
    {
        return array_merge($state, [
            'current_position_seconds' => $this->computePosition($state, $nowMs),
            'server_time_ms' => $nowMs,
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
