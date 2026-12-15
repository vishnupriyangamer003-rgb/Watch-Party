<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessDeletionJob;
use App\Models\DeletionJob;
use App\Models\RoomMember;
use App\Models\Video;
use App\Models\WatchRoom;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VideoDeletionController extends Controller
{
    public function __construct(
        private readonly AuditService $audit,
    ) {}

    public function destroy(Request $request, WatchRoom $room, Video $video): JsonResponse
    {
        $user = $request->user();

        if ($video->room_id !== $room->id) {
            return response()->json(['message' => 'Video not in this room.'], 404);
        }

        $membership = RoomMember::where('room_id', $room->id)
            ->where('user_id', $user->id)
            ->where('is_banned', false)
            ->first();

        $isAdmin = $user->role === 'admin';
        $isOwner = $video->owner_id === $user->id;
        $isRoomStaff = $membership && in_array($membership->role, ['owner', 'moderator'], true);

        if (! $isAdmin && ! $isOwner && ! $isRoomStaff) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        if ($video->deleted_at === null) {
            $video->update(['deleted_at' => now()]);
        }

        $job = DeletionJob::create([
            'target_type' => 'video',
            'target_id' => $video->id,
            'status' => 'pending',
            'attempts' => 0,
            'max_attempts' => 5,
            'requested_by' => $user->id,
        ]);

        ProcessDeletionJob::dispatch($job->id);

        $this->audit->log(
            $user,
            'video.deletion_requested',
            'video',
            $video->id,
            ['deletion_job_id' => $job->id],
            $request
        );

        return response()->json([
            'status' => 'deletion_pending',
            'message' => 'Deletion pending verification.',
            'deletion_job' => [
                'id' => $job->id,
                'status' => $job->status,
            ],
        ], 202);
    }
}
