<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Models\ConfigurationHistory;
use App\Models\ScheduledStream;
use App\Models\StorageMigration;
use App\Models\User;
use App\Models\Video;
use App\Models\WatchRoom;
use App\Services\Config\EnvironmentModeService;
use App\Services\Config\FeatureFlagService;
use App\Services\Config\StorageHealthService;
use App\Services\Config\StorageManagerService;
use App\Services\Config\SystemSettingService;
use App\Services\Media\VideoRetentionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Throwable;

class SuperAdminController extends Controller
{
    public function __construct(
        private readonly SystemSettingService $settings,
        private readonly FeatureFlagService $flags,
        private readonly EnvironmentModeService $envMode,
        private readonly StorageHealthService $storageHealth,
        private readonly StorageManagerService $storageManager,
    ) {}

    public function dashboard(): JsonResponse
    {
        $dbOk = true;
        try {
            DB::select('SELECT 1');
        } catch (Throwable) {
            $dbOk = false;
        }

        $failedJobs = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
        $pendingJobs = Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0;

        return response()->json([
            'app_env' => config('app.env'),
            'app_mode' => $this->envMode->currentMode(),
            'users' => [
                'total' => User::count(),
                'active' => User::where('is_active', true)->count(),
                'online' => User::where('last_seen_at', '>', now()->subMinutes(5))->count(),
            ],
            'rooms' => [
                'total' => WatchRoom::count(),
                'active' => WatchRoom::where('status', 'active')->count(),
            ],
            'videos' => [
                'total' => Video::whereNull('deleted_at')->count(),
                'failed_uploads' => Video::where('upload_status', 'failed')->count(),
                'storage_used_bytes' => app(VideoRetentionService::class)->totalHistoryBytes(),
            ],
            'scheduled_streams' => [
                'scheduled' => ScheduledStream::where('status', 'scheduled')->count(),
                'live' => ScheduledStream::where('status', 'live')->count(),
            ],
            'notifications' => [
                'pending_unread' => AppNotification::where('is_read', false)->count(),
            ],
            'queues' => [
                'pending' => $pendingJobs,
                'failed' => $failedJobs,
            ],
            'health' => [
                'database' => $dbOk ? 'ok' : 'error',
                'storage' => $this->storageHealth->providersStatus(),
            ],
        ]);
    }

    public function settings(): JsonResponse
    {
        return response()->json([
            'settings' => array_values($this->settings->all()),
        ]);
    }

    public function updateSetting(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'key' => ['required', 'string', 'max:120'],
            'value' => ['required'],
        ]);

        $setting = $this->settings->set($validated['key'], $validated['value'], $request->user(), $request);

        return response()->json([
            'setting' => [
                'group' => $setting->group,
                'key' => $setting->key,
                'value' => $setting->typedValue(),
                'version' => $setting->version,
            ],
        ]);
    }

    public function settingsHistory(): JsonResponse
    {
        $items = ConfigurationHistory::with('actor:id,username')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return response()->json(['history' => $items]);
    }

    public function restoreSetting(Request $request, ConfigurationHistory $history): JsonResponse
    {
        $setting = $this->settings->restoreHistory($history, $request->user(), $request);

        return response()->json([
            'message' => "Restored {$setting->key} to previous value.",
            'setting' => [
                'key' => $setting->key,
                'value' => $setting->typedValue(),
                'version' => $setting->version,
            ],
        ]);
    }

    public function features(): JsonResponse
    {
        return response()->json([
            'features' => array_values($this->flags->all()),
        ]);
    }

    public function updateFeature(Request $request, string $key): JsonResponse
    {
        $validated = $request->validate([
            'is_enabled' => ['required', 'boolean'],
        ]);

        $flag = $this->flags->setFlag($key, (bool) $validated['is_enabled'], $request->user(), $request);

        return response()->json([
            'feature' => [
                'key' => $flag->key,
                'name' => $flag->name,
                'is_enabled' => (bool) $flag->is_enabled,
            ],
        ]);
    }

    public function environmentMode(): JsonResponse
    {
        return response()->json([
            'app_env' => config('app.env'),
            'app_mode' => $this->envMode->currentMode(),
            'available_modes' => EnvironmentModeService::MODES,
        ]);
    }

    public function updateEnvironmentMode(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mode' => ['required', 'string', 'in:'.implode(',', EnvironmentModeService::MODES)],
            'confirmed' => ['nullable', 'boolean'],
        ]);

        try {
            $mode = $this->envMode->setMode(
                $validated['mode'],
                $request->user(),
                (bool) ($validated['confirmed'] ?? false),
                $request
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'app_env' => config('app.env'),
            'app_mode' => $mode,
        ]);
    }

    public function storageHealth(): JsonResponse
    {
        return response()->json([
            'active_backend' => config('watchparty.storage_backend'),
            'providers' => $this->storageHealth->providersStatus(),
        ]);
    }

    public function testStorageProvider(string $provider): JsonResponse
    {
        $result = $this->storageHealth->testProvider($provider);

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function previewStorageMigration(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'source_provider' => ['required', 'string', 'in:r2,local,google_drive'],
            'destination_provider' => ['required', 'string', 'in:r2,local,google_drive', 'different:source_provider'],
        ]);

        return response()->json([
            'preview' => $this->storageManager->previewMigration(
                $validated['source_provider'],
                $validated['destination_provider']
            ),
        ]);
    }

    public function executeStorageMigration(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'source_provider' => ['required', 'string', 'in:r2,local,google_drive'],
            'destination_provider' => ['required', 'string', 'in:r2,local,google_drive', 'different:source_provider'],
            'confirmed' => ['required', 'accepted'],
        ]);

        $migration = $this->storageManager->executeMigration(
            $validated['source_provider'],
            $validated['destination_provider'],
            $request->user(),
            $request
        );

        return response()->json(['migration' => $migration], 201);
    }

    public function listStorageMigrations(): JsonResponse
    {
        return response()->json([
            'migrations' => StorageMigration::orderByDesc('id')->limit(20)->get(),
        ]);
    }

    public function queueStatus(): JsonResponse
    {
        $pending = Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0;
        $failed = Schema::hasTable('failed_jobs')
            ? DB::table('failed_jobs')->select('id', 'queue', 'failed_at')->orderByDesc('id')->limit(25)->get()
            : [];

        return response()->json([
            'pending_count' => $pending,
            'failed_count' => is_countable($failed) ? count($failed) : 0,
            'failed_jobs' => $failed,
        ]);
    }

    public function retryFailedJobs(): JsonResponse
    {
        Artisan::call('queue:retry', ['id' => ['all']]);

        return response()->json(['message' => 'Queued failed jobs for retry.']);
    }

    public function systemHealth(): JsonResponse
    {
        $dbOk = true;
        try {
            DB::select('SELECT 1');
        } catch (Throwable) {
            $dbOk = false;
        }

        return response()->json([
            'laravel' => 'ok',
            'database' => $dbOk ? 'ok' : 'error',
            'app_mode' => $this->envMode->currentMode(),
            'storage' => $this->storageHealth->providersStatus(),
        ]);
    }
}
