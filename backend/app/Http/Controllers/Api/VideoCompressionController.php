<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\CompressVideoJob;
use App\Models\CompressionJob;
use App\Models\RoomMember;
use App\Models\User;
use App\Models\Video;
use App\Models\WatchRoom;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VideoCompressionController extends Controller
{
    public function status(Request $request, WatchRoom $room, Video $video): JsonResponse
    {
        if ($video->room_id !== $room->id || ! $this->activeMembership($room, $request->user())) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $latestJob = CompressionJob::where('video_id', $video->id)->latest('id')->first();

        return response()->json([
            'video_id' => $video->id,
            'processing_status' => $video->processing_status,
            'failure_reason' => $video->failure_reason,
            'original_size_bytes' => $video->original_size_bytes,
            'compressed_size_bytes' => $video->compressed_size_bytes,
            'job' => $latestJob ? [
                'id' => $latestJob->id,
                'status' => $latestJob->status,
                'attempts' => $latestJob->attempts,
                'max_attempts' => $latestJob->max_attempts,
                'error' => $latestJob->error,
            ] : null,
        ]);
    }

    public function queue(Request $request, WatchRoom $room, Video $video): JsonResponse
    {
        return $this->dispatchCompression($request->user(), $room, $video, isRetry: false);
    }

    public function retry(Request $request, WatchRoom $room, Video $video): JsonResponse
    {
        return $this->dispatchCompression($request->user(), $room, $video, isRetry: true);
    }

    private function dispatchCompression(User $user, WatchRoom $room, Video $video, bool $isRetry): JsonResponse
    {
        if ($video->room_id !== $room->id) {
            return response()->json(['message' => 'Video not in this room.'], 404);
        }

        $membership = $this->activeMembership($room, $user);
        $isAdmin = $user->role === 'admin';
        $isRoomStaff = $membership && in_array($membership->role, ['owner', 'host', 'moderator'], true);

        if (! $isAdmin && ! $isRoomStaff) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        if ($video->upload_status !== 'uploaded' || ! $video->original_file_id) {
            return response()->json(['message' => 'Video must finish uploading before compression.'], 422);
        }

        if ($isRetry && $video->processing_status !== 'failed') {
            return response()->json(['message' => 'Only failed videos can be retried.'], 409);
        }

        $activeExists = CompressionJob::where('video_id', $video->id)
            ->whereIn('status', ['queued', 'running'])
            ->exists();

        if ($activeExists) {
            return response()->json(['message' => 'Compression is already queued or running for this video.'], 409);
        }

        $job = CompressionJob::create([
            'video_id' => $video->id,
            'status' => 'queued',
            'attempts' => 0,
            'max_attempts' => 3,
        ]);

        $video->update(['processing_status' => 'queued', 'failure_reason' => null]);

        CompressVideoJob::dispatch($job->id);

        return response()->json([
            'job' => [
                'id' => $job->id,
                'video_id' => $video->id,
                'status' => $job->status,
            ],
        ], 202);
    }

    private function activeMembership(WatchRoom $room, User $user): ?RoomMember
    {
        return RoomMember::where('room_id', $room->id)
            ->where('user_id', $user->id)
            ->where('is_banned', false)
            ->first();
    }
}
