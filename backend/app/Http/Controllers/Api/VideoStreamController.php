<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RoomMember;
use App\Models\User;
use App\Models\Video;
use App\Models\WatchRoom;
use App\Services\Storage\StorageException;
use App\Services\Storage\StorageFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VideoStreamController extends Controller
{
    public function __construct(
        private readonly StorageFactory $storageFactory,
    ) {}

    public function stream(Request $request, WatchRoom $room, Video $video): StreamedResponse|JsonResponse
    {
        $user = $request->user();
        if (! $this->activeMembership($room, $user)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        if ($room->status !== 'active') {
            return response()->json(['message' => 'Room is closed.'], 410);
        }

        if ($video->room_id !== $room->id || $video->deleted_at !== null) {
            return response()->json(['message' => 'Video not available.'], 410);
        }

        $storageFile = $video->processedFile ?? $video->originalFile;
        if (! $storageFile || $storageFile->deletion_state === 'deleted') {
            return response()->json(['message' => 'Video file not available.'], 404);
        }

        $rangeHeader = $request->header('Range');
        if ($rangeHeader !== null && ! preg_match('/^bytes=\d*-\d*$/', trim($rangeHeader))) {
            return response()->json(['message' => 'Invalid Range header.'], 416);
        }

        try {
            $provider = $this->storageFactory->provider($storageFile->provider);
            $result = $provider->streamFile($storageFile->provider_file_id, $rangeHeader);
        } catch (StorageException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }

        $status = (int) ($result['status'] ?? ($rangeHeader ? 206 : 200));
        $headers = array_merge([
            'Accept-Ranges' => 'bytes',
            'Cache-Control' => 'private, no-store',
        ], $result['headers'] ?? []);

        return response()->stream($result['stream'], $status, $headers);
    }

    private function activeMembership(WatchRoom $room, User $user): ?RoomMember
    {
        return RoomMember::where('room_id', $room->id)
            ->where('user_id', $user->id)
            ->where('is_banned', false)
            ->first();
    }
}
