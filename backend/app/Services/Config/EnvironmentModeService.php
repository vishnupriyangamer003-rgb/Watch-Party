<?php

namespace App\Services\Config;

use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\Request;
use InvalidArgumentException;

class EnvironmentModeService
{
    public const MODE_LOCAL_TESTING = 'local_testing';
    public const MODE_LIVE_PRODUCTION = 'live_production';
    public const MODE_MAINTENANCE = 'maintenance';

    public const MODES = [
        self::MODE_LOCAL_TESTING,
        self::MODE_LIVE_PRODUCTION,
        self::MODE_MAINTENANCE,
    ];

    public function __construct(
        private readonly SystemSettingService $settings,
        private readonly AuditService $audit,
    ) {}

    public function currentMode(): string
    {
        $mode = (string) $this->settings->get('general.app_mode', self::MODE_LOCAL_TESTING);

        return in_array($mode, self::MODES, true) ? $mode : self::MODE_LOCAL_TESTING;
    }

    public function isMaintenance(): bool
    {
        return $this->currentMode() === self::MODE_MAINTENANCE;
    }

    public function isLocalTesting(): bool
    {
        return $this->currentMode() === self::MODE_LOCAL_TESTING;
    }

    public function setMode(string $mode, User $actor, bool $confirmed = false, ?Request $request = null): string
    {
        if (! in_array($mode, self::MODES, true)) {
            throw new InvalidArgumentException("Unsupported operational mode: {$mode}");
        }

        if ($mode === self::MODE_LIVE_PRODUCTION && ! $confirmed) {
            throw new InvalidArgumentException('Explicit confirmation is required before switching to live_production mode.');
        }

        $previous = $this->currentMode();
        $this->settings->set('general.app_mode', $mode, $actor, $request);

        $this->audit->log($actor, 'environment_mode.changed', 'system', null, [
            'from' => $previous,
            'to' => $mode,
            'app_env' => config('app.env'),
        ], $request);

        return $mode;
    }
}
