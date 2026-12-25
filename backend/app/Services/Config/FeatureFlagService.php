<?php

namespace App\Services\Config;

use App\Models\FeatureFlag;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class FeatureFlagService
{
    private const CACHE_KEY = 'watchparty:feature_flags';

    /**
     * @var array<string, array{name: string, description: string, enabled: bool}>
     */
    public const DEFAULTS = [
        'user_registration' => ['name' => 'User Registration', 'description' => 'Allow new user accounts', 'enabled' => true],
        'room_creation' => ['name' => 'Room Creation', 'description' => 'Allow users to create watch rooms', 'enabled' => true],
        'video_upload' => ['name' => 'Video Upload', 'description' => 'Allow room admins to upload videos', 'enabled' => true],
        'video_deletion' => ['name' => 'Video Deletion', 'description' => 'Allow room admins to delete videos', 'enabled' => true],
        'live_chat' => ['name' => 'Live Chat', 'description' => 'Allow room chat messages', 'enabled' => true],
        'emoji_reactions' => ['name' => 'Emoji Reactions', 'description' => 'Allow emoji reactions in chat', 'enabled' => true],
        'scheduled_playback' => ['name' => 'Scheduled Playback', 'description' => 'Allow scheduling future room streams', 'enabled' => true],
        'push_notifications' => ['name' => 'Push Notifications', 'description' => 'Allow Firebase push notifications', 'enabled' => true],
        'invite_codes' => ['name' => 'Invite Codes', 'description' => 'Allow joining rooms via invite code', 'enabled' => true],
        'member_moderation' => ['name' => 'Member Moderation', 'description' => 'Allow kick/ban/unban moderation', 'enabled' => true],
        'video_seeking' => ['name' => 'Video Seeking', 'description' => 'Allow admin seeking controls', 'enabled' => true],
        'admin_playback_controls' => ['name' => 'Admin Playback Controls', 'description' => 'Allow play/pause/change video commands', 'enabled' => true],
    ];

    public function __construct(
        private readonly AuditService $audit,
    ) {}

    /**
     * @return array<string, array<string, mixed>>
     */
    public function all(): array
    {
        $stored = Cache::remember(self::CACHE_KEY, 300, function (): array {
            return FeatureFlag::all()->keyBy('key')->map(fn (FeatureFlag $f) => [
                'key' => $f->key,
                'name' => $f->name,
                'description' => $f->description,
                'is_enabled' => (bool) $f->is_enabled,
                'environments' => $f->environments ?? ['local_testing', 'live_production'],
                'updated_at' => $f->updated_at?->toIso8601String(),
            ])->all();
        });

        $merged = [];
        foreach (self::DEFAULTS as $key => $def) {
            $merged[$key] = $stored[$key] ?? [
                'key' => $key,
                'name' => $def['name'],
                'description' => $def['description'],
                'is_enabled' => $def['enabled'],
                'environments' => ['local_testing', 'live_production'],
                'updated_at' => null,
            ];
        }

        return $merged;
    }

    public function isEnabled(string $key): bool
    {
        $all = $this->all();

        return (bool) ($all[$key]['is_enabled'] ?? true);
    }

    public function setFlag(string $key, bool $enabled, User $actor, ?Request $request = null): FeatureFlag
    {
        $def = self::DEFAULTS[$key] ?? ['name' => $key, 'description' => null];

        $flag = FeatureFlag::updateOrCreate(
            ['key' => $key],
            [
                'name' => $def['name'],
                'description' => $def['description'],
                'is_enabled' => $enabled,
                'updated_by' => $actor->id,
            ]
        );

        Cache::forget(self::CACHE_KEY);

        $this->audit->log($actor, 'feature_flag.updated', 'feature_flag', $flag->id, [
            'key' => $key,
            'is_enabled' => $enabled,
        ], $request);

        return $flag;
    }
}
