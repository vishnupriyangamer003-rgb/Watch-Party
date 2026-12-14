<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\ChatMessage;
use App\Models\User;
use App\Models\WatchRoom;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
                'backend' => 'terabox',
                'status' => 'awaiting_phase_2_gate',
            ],
        ]);
    }

    public function users(Request $request): JsonResponse
    {
        $query = User::with('profile')->orderByDesc('id');

        if ($q = $request->query('q')) {
            $query->where(function ($sub) use ($q): void {
                $sub->where('username', 'like', "%{$q}%")
                    ->orWhere('email', 'like', "%{$q}%");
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
}
