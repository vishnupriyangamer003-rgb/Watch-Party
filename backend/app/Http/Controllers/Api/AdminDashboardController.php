<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Jobs\ProcessDeletionJob;
use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\ChatMessage;
use App\Models\DeletionJob;
use App\Models\StorageProviderSetting;
use App\Models\User;
use App\Models\WatchRoom;
use App\Services\AuditService;
use App\Services\Media\VideoRetentionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminDashboardController extends Controller
{
    public function __construct(
        private readonly AuditService $audit,
    ) {}

    public function overview(): JsonResponse
    {
        return response()->json([
            'users' => [
                'total' => User::count(),
                'active' => User::where('is_active', true)->count(),
                'online' => User::where('last_seen_at', '>', now()->subMinutes(5))->count(),
            ],
            'rooms' => [
                'total' => WatchRoom::count(),
                'active' => WatchRoom::where('status', 'active')->count(),
                'closed' => WatchRoom::where('status', 'closed')->count(),
            ],
            'chat' => [
                'messages_total' => ChatMessage::count(),
            ],
            'notifications' => [
                'unread_total' => AppNotification::where('is_read', false)->count(),
            ],
            'storage' => [
                'backend' => config('watchparty.storage_backend'),
                'status' => 'configured',
                'history_cap_bytes' => (int) config('watchparty.video_history_cap_bytes', 10737418240),
                'history_used_bytes' => app(VideoRetentionService::class)->totalHistoryBytes(),
                'providers' => StorageProviderSetting::orderBy('id')->get()->map(
                    fn (StorageProviderSetting $s) => [
                        'provider' => $s->provider,
                        'is_enabled' => (bool) $s->is_enabled,
                        'is_primary' => (bool) $s->is_primary,
                        'has_credentials' => $s->hasCredentials(),
                    ]
                ),
            ],
        ]);
    }

    public function users(Request $request): JsonResponse
    {
        $query = User::with('profile')->orderByDesc('id');

        if ($q = $request->query('q')) {
            $pattern = '%'.strtolower($q).'%';
            $query->where(function ($sub) use ($pattern): void {
                $sub->whereRaw('LOWER(username) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$pattern]);
            });
        }

        if ($role = $request->query('role')) {
            $query->where('role', $role);
        }

        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $users = $query->paginate(30);

        return response()->json([
            'users' => UserResource::collection($users->items()),
            'meta' => [
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'total' => $users->total(),
            ],
        ]);
    }

    public function updateUserStatus(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        if ($user->id === $request->user()->id && ! $validated['is_active']) {
            return response()->json(['message' => 'Cannot deactivate your own admin account.'], 422);
        }

        $user->update(['is_active' => $validated['is_active']]);

        if (! $validated['is_active']) {
            $user->tokens()->delete();
        }

        $this->audit->log(
            $request->user(),
            $validated['is_active'] ? 'user.activated' : 'user.deactivated',
            'user',
            $user->id,
            ['is_active' => $validated['is_active']],
            $request
        );

        return response()->json([
            'user' => new UserResource($user->fresh('profile')),
        ]);
    }

    public function rooms(Request $request): JsonResponse
    {
        $query = WatchRoom::with('owner')->withCount('activeMembers')->orderByDesc('id');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $rooms = $query->paginate(30);

        return response()->json([
            'rooms' => collect($rooms->items())->map(fn (WatchRoom $r) => [
                'id' => $r->id,
                'name' => $r->name,
                'invite_code' => $r->invite_code,
                'status' => $r->status,
                'member_count' => $r->active_members_count,
                'max_members' => $r->max_members,
                'owner' => [
                    'id' => $r->owner->id,
                    'username' => $r->owner->username,
                ],
                'created_at' => $r->created_at?->toIso8601String(),
            ]),
            'meta' => [
                'current_page' => $rooms->currentPage(),
                'last_page' => $rooms->lastPage(),
                'total' => $rooms->total(),
            ],
        ]);
    }

    public function closeRoom(Request $request, WatchRoom $room): JsonResponse
    {
        if ($room->status !== 'closed') {
            $room->update(['status' => 'closed']);
            app(VideoRetentionService::class)->pruneToCap(null, $request->user());

            $this->audit->log(
                $request->user(),
                'room.admin_closed',
                'room',
                $room->id,
                ['invite_code' => $room->invite_code],
                $request
            );
        }

        return response()->json(['message' => 'Room closed by admin.']);
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $query = AuditLog::with('actor')->orderByDesc('id');

        if ($action = $request->query('action')) {
            $query->where('action', $action);
        }

        if ($targetType = $request->query('target_type')) {
            $query->where('target_type', $targetType);
        }

        if ($actorId = $request->query('actor_id')) {
            $query->where('actor_id', (int) $actorId);
        }

        $logs = $query->paginate(50);

        return response()->json([
            'audit_logs' => collect($logs->items())->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'target_type' => $log->target_type,
                'target_id' => $log->target_id,
                'details' => $log->details,
                'ip_address' => $log->ip_address,
                'actor' => $log->actor ? [
                    'id' => $log->actor->id,
                    'username' => $log->actor->username,
                ] : null,
                'created_at' => $log->created_at?->toIso8601String(),
            ]),
            'meta' => [
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                'total' => $logs->total(),
            ],
        ]);
    }

    public function storageProviders(): JsonResponse
    {
        $providers = StorageProviderSetting::orderBy('id')->get()->map(
            fn (StorageProviderSetting $s) => $this->formatStorageProvider($s)
        );

        return response()->json([
            'storage_providers' => $providers,
        ]);
    }

    public function updateStorageProvider(Request $request, string $provider): JsonResponse
    {
        if (! in_array($provider, StorageProviderSetting::PROVIDERS, true)) {
            return response()->json(['message' => 'Unknown storage provider.'], 404);
        }

        $validated = $request->validate([
            'is_enabled' => ['sometimes', 'boolean'],
            'is_primary' => ['sometimes', 'boolean'],
            'credentials' => ['sometimes', 'nullable', 'array'],
        ]);

        $setting = StorageProviderSetting::firstOrCreate(['provider' => $provider]);

        DB::transaction(function () use ($setting, $validated, $request): void {
            if (array_key_exists('is_enabled', $validated)) {
                $setting->is_enabled = (bool) $validated['is_enabled'];
            }

            if (array_key_exists('is_primary', $validated)) {
                $isPrimary = (bool) $validated['is_primary'];
                $setting->is_primary = $isPrimary;
                if ($isPrimary) {
                    $setting->is_enabled = true;
                    StorageProviderSetting::where('provider', '!=', $setting->provider)
                        ->update(['is_primary' => false]);
                }
            }

            if (! $setting->is_enabled) {
                $setting->is_primary = false;
            }

            if (array_key_exists('credentials', $validated)) {
                if ($validated['credentials'] === null) {
                    $setting->credentials_encrypted = null;
                } else {
                    $setting->setCredentials($validated['credentials']);
                }
            }

            $setting->updated_by = $request->user()->id;
            $setting->save();

            $this->audit->log(
                $request->user(),
                'storage.provider_updated',
                'storage',
                $setting->id,
                [
                    'provider' => $setting->provider,
                    'is_enabled' => $setting->is_enabled,
                    'is_primary' => $setting->is_primary,
                    'credentials_updated' => array_key_exists('credentials', $validated),
                ],
                $request
            );
        });

        return response()->json([
            'storage_provider' => $this->formatStorageProvider($setting->fresh()),
        ]);
    }

    public function pruneStorageHistory(Request $request, VideoRetentionService $retention): JsonResponse
    {
        $result = $retention->pruneToCap(null, $request->user());

        return response()->json($result);
    }

    public function deletionJobs(Request $request): JsonResponse
    {
        $query = DeletionJob::orderByDesc('id');
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $jobs = $query->paginate(30);

        return response()->json([
            'deletion_jobs' => collect($jobs->items())->map(fn (DeletionJob $j) => [
                'id' => $j->id,
                'target_type' => $j->target_type,
                'target_id' => $j->target_id,
                'status' => $j->status,
                'attempts' => $j->attempts,
                'max_attempts' => $j->max_attempts,
                'last_error' => $j->last_error,
                'next_retry_at' => $j->next_retry_at?->toIso8601String(),
                'created_at' => $j->created_at?->toIso8601String(),
            ]),
        ]);
    }

    public function retryDeletionJob(Request $request, DeletionJob $deletionJob): JsonResponse
    {
        if ($deletionJob->status === 'verified') {
            return response()->json(['message' => 'Deletion job is already verified.'], 409);
        }

        $deletionJob->update([
            'status' => 'pending',
            'next_retry_at' => null,
            'last_error' => null,
        ]);

        ProcessDeletionJob::dispatch($deletionJob->id);

        $this->audit->log(
            $request->user(),
            'deletion.retried',
            $deletionJob->target_type,
            $deletionJob->target_id,
            ['deletion_job_id' => $deletionJob->id],
            $request
        );

        return response()->json([
            'status' => 'deletion_pending',
            'deletion_job_id' => $deletionJob->id,
        ], 202);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatStorageProvider(StorageProviderSetting $setting): array
    {
        return [
            'id' => $setting->id,
            'provider' => $setting->provider,
            'is_enabled' => (bool) $setting->is_enabled,
            'is_primary' => (bool) $setting->is_primary,
            'has_credentials' => $setting->hasCredentials(),
            'updated_at' => $setting->updated_at?->toIso8601String(),
        ];
    }
}
