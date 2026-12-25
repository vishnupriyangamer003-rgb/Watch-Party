<?php

namespace App\Services\Config;

use App\Models\ConfigurationHistory;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class SystemSettingService
{
    private const CACHE_KEY = 'watchparty:system_settings';

    /**
     * @var array<string, array{group: string, value: string, type: string, description: string}>
     */
    public const DEFAULTS = [
        'general.app_name' => ['group' => 'general', 'value' => 'Watch Party', 'type' => 'string', 'description' => 'Application display name'],
        'general.app_mode' => ['group' => 'general', 'value' => 'local_testing', 'type' => 'string', 'description' => 'Operational mode: local_testing | live_production | maintenance'],
        'general.default_timezone' => ['group' => 'general', 'value' => 'UTC', 'type' => 'string', 'description' => 'Default timezone'],
        'general.registration_enabled' => ['group' => 'general', 'value' => 'true', 'type' => 'boolean', 'description' => 'Allow new registrations'],
        'users.max_devices_per_user' => ['group' => 'users', 'value' => '5', 'type' => 'integer', 'description' => 'Maximum FCM device tokens per user'],
        'rooms.max_members_default' => ['group' => 'rooms', 'value' => '10', 'type' => 'integer', 'description' => 'Default room member limit'],
        'rooms.max_rooms_per_user' => ['group' => 'rooms', 'value' => '10', 'type' => 'integer', 'description' => 'Maximum active rooms per user'],
        'videos.max_upload_size_mb' => ['group' => 'videos', 'value' => '2048', 'type' => 'integer', 'description' => 'Maximum video upload size in MB'],
        'videos.max_videos_per_room' => ['group' => 'videos', 'value' => '50', 'type' => 'integer', 'description' => 'Maximum videos per room'],
        'videos.signed_url_ttl_seconds' => ['group' => 'videos', 'value' => '1800', 'type' => 'integer', 'description' => 'Signed download URL expiration in seconds'],
        'playback.heartbeat_interval_seconds' => ['group' => 'playback', 'value' => '2', 'type' => 'integer', 'description' => 'Playback sync heartbeat interval in seconds'],
        'playback.sync_tolerance_seconds' => ['group' => 'playback', 'value' => '2', 'type' => 'integer', 'description' => 'Playback drift correction threshold in seconds'],
        'chat.max_message_length' => ['group' => 'chat', 'value' => '1000', 'type' => 'integer', 'description' => 'Maximum chat message length'],
        'notifications.stream_started_enabled' => ['group' => 'notifications', 'value' => 'true', 'type' => 'boolean', 'description' => 'Send stream started notifications'],
        'security.login_rate_limit_per_min' => ['group' => 'security', 'value' => '10', 'type' => 'integer', 'description' => 'Max login attempts per minute'],
    ];

    public function __construct(
        private readonly AuditService $audit,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        $stored = Cache::remember(self::CACHE_KEY, 300, function (): array {
            return SystemSetting::all()->keyBy('key')->map(fn (SystemSetting $s) => [
                'group' => $s->group,
                'key' => $s->key,
                'value' => $s->typedValue(),
                'raw_value' => $s->value,
                'type' => $s->type,
                'description' => $s->description,
                'version' => $s->version,
                'updated_at' => $s->updated_at?->toIso8601String(),
            ])->all();
        });

        $merged = [];
        foreach (self::DEFAULTS as $key => $def) {
            $merged[$key] = $stored[$key] ?? [
                'group' => $def['group'],
                'key' => $key,
                'value' => $this->castValue($def['value'], $def['type']),
                'raw_value' => $def['value'],
                'type' => $def['type'],
                'description' => $def['description'],
                'version' => 1,
                'updated_at' => null,
            ];
        }

        foreach ($stored as $key => $item) {
            if (! isset($merged[$key])) {
                $merged[$key] = $item;
            }
        }

        return $merged;
    }

    public function get(string $key, mixed $fallback = null): mixed
    {
        $all = $this->all();

        return $all[$key]['value'] ?? $fallback;
    }

    public function set(string $key, mixed $value, User $actor, ?Request $request = null): SystemSetting
    {
        $def = self::DEFAULTS[$key] ?? null;
        $group = $def['group'] ?? explode('.', $key)[0];
        $type = $def['type'] ?? (is_bool($value) ? 'boolean' : (is_int($value) ? 'integer' : 'string'));
        $raw = is_bool($value) ? ($value ? 'true' : 'false') : (is_array($value) ? json_encode($value, JSON_THROW_ON_ERROR) : (string) $value);

        $existing = SystemSetting::where('key', $key)->first();
        $oldRaw = $existing?->value ?? ($def['value'] ?? null);

        $setting = SystemSetting::updateOrCreate(
            ['key' => $key],
            [
                'group' => $group,
                'value' => $raw,
                'type' => $type,
                'description' => $existing?->description ?? ($def['description'] ?? null),
                'version' => ($existing?->version ?? 0) + 1,
                'updated_by' => $actor->id,
            ]
        );

        ConfigurationHistory::create([
            'setting_key' => $key,
            'old_value' => $oldRaw,
            'new_value' => $raw,
            'changed_by' => $actor->id,
            'created_at' => now(),
        ]);

        Cache::forget(self::CACHE_KEY);

        $this->audit->log($actor, 'system_setting.updated', 'system_setting', $setting->id, [
            'key' => $key,
            'old_value' => $oldRaw,
            'new_value' => $raw,
        ], $request);

        return $setting;
    }

    public function restoreHistory(ConfigurationHistory $history, User $actor, ?Request $request = null): SystemSetting
    {
        return $this->set($history->setting_key, (string) ($history->old_value ?? ''), $actor, $request);
    }

    private function castValue(string $value, string $type): mixed
    {
        return match ($type) {
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'integer' => (int) $value,
            'json' => json_decode($value, true),
            default => $value,
        };
    }
}
