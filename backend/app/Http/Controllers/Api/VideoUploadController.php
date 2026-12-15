<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RoomMember;
use App\Models\StorageFile;
use App\Models\User;
use App\Models\Video;
use App\Models\VideoUpload;
use App\Models\WatchRoom;
use App\Services\Storage\StorageException;
use App\Services\Storage\StorageFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class VideoUploadController extends Controller
{
    private const ALLOWED_MIME_TYPES = [
        'video/mp4',
        'video/webm',
        'video/x-matroska',
        'video/quicktime',
    ];

    private const ALLOWED_EXTENSIONS = ['mp4', 'webm', 'mkv', 'mov'];

    public function __construct(
        private readonly StorageFactory $storageFactory,
    ) {}

    public function index(Request $request, WatchRoom $room): JsonResponse
    {
        if (! $this->activeMembership($room, $request->user())) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $videos = Video::where('room_id', $room->id)
            ->whereNull('deleted_at')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'videos' => $videos->map(fn (Video $v) => $this->formatVideo($v)),
        ]);
    }

    public function initUpload(Request $request, WatchRoom $room): JsonResponse
    {
        $user = $request->user();
        $membership = $this->activeMembership($room, $user);

        if (! $membership || ! in_array($membership->role, ['owner', 'host', 'moderator'], true)) {
            return response()->json(['message' => 'Only room owner, host, or moderator can upload videos.'], 403);
        }

        $maxBytes = (int) config('watchparty.max_upload_size_bytes', 2147483648);
        $quotaBytes = (int) config('watchparty.storage_user_quota_bytes', 5368709120);

        $validated = $request->validate([
            'title' => ['required', 'string', 'min:1', 'max:200'],
            'filename' => ['required', 'string', 'max:500'],
            'mime_type' => ['required', 'string', 'in:'.implode(',', self::ALLOWED_MIME_TYPES)],
            'size_bytes' => ['required', 'integer', 'min:1', "max:{$maxBytes}"],
        ]);

        $ext = strtolower(pathinfo($validated['filename'], PATHINFO_EXTENSION));
        if (! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            return response()->json(['message' => 'Unsupported video file extension.'], 422);
        }

        $usedBytes = (int) Video::where('owner_id', $user->id)
            ->whereNull('deleted_at')
            ->sum('original_size_bytes');

        if (($usedBytes + (int) $validated['size_bytes']) > $quotaBytes) {
            return response()->json(['message' => 'User storage quota exceeded.'], 422);
        }

        try {
            $provider = $this->storageFactory->activeProvider();
            $storagePath = 'WatchParty/originals/'.Str::uuid()->toString().".{$ext}";
            $resumableUri = $provider->initResumableUpload(
                $storagePath,
                $validated['mime_type'],
                (int) $validated['size_bytes']
            );
        } catch (StorageException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }

        [$video, $upload] = DB::transaction(function () use ($validated, $user, $room, $resumableUri): array {
            $video = Video::create([
                'owner_id' => $user->id,
                'room_id' => $room->id,
                'source_type' => 'upload',
                'title' => $validated['title'],
                'original_filename' => basename($validated['filename']),
                'original_size_bytes' => (int) $validated['size_bytes'],
                'mime_type' => $validated['mime_type'],
                'visibility' => 'room',
                'upload_status' => 'uploading',
                'processing_status' => 'none',
            ]);

            $upload = VideoUpload::create([
                'video_id' => $video->id,
                'resumable_uri' => $resumableUri,
                'bytes_sent' => 0,
                'status' => 'active',
                'expires_at' => now()->addHours(24),
            ]);

            return [$video, $upload];
        });

        return response()->json([
            'video' => $this->formatVideo($video),
            'upload' => [
                'id' => $upload->id,
                'bytes_sent' => $upload->bytes_sent,
                'status' => $upload->status,
                'provider' => $provider->providerName(),
                'expires_at' => $upload->expires_at?->toIso8601String(),
            ],
        ], 201);
    }

    public function updateProgress(Request $request, WatchRoom $room, Video $video): JsonResponse
    {
        if (! $this->canManageVideo($room, $video, $request->user())) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'bytes_sent' => ['required', 'integer', 'min:0'],
        ]);

        $upload = VideoUpload::where('video_id', $video->id)
            ->where('status', 'active')
            ->latest('id')
            ->first();

        if (! $upload) {
            return response()->json(['message' => 'No active upload session.'], 409);
        }

        $clamped = min((int) $validated['bytes_sent'], (int) ($video->original_size_bytes ?? $validated['bytes_sent']));
        $upload->update(['bytes_sent' => $clamped]);

        return response()->json([
            'upload' => [
                'id' => $upload->id,
                'bytes_sent' => $upload->bytes_sent,
                'status' => $upload->status,
            ],
        ]);
    }

    public function completeUpload(Request $request, WatchRoom $room, Video $video): JsonResponse
    {
        if (! $this->canManageVideo($room, $video, $request->user())) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $upload = VideoUpload::where('video_id', $video->id)
            ->where('status', 'active')
            ->latest('id')
            ->first();

        if (! $upload) {
            return response()->json(['message' => 'No active upload session.'], 409);
        }

        $validated = $request->validate([
            'provider_file_id' => ['required', 'string', 'max:128'],
            'storage_path' => ['required', 'string', 'max:500'],
        ]);

        try {
            $provider = $this->storageFactory->activeProvider();
            $verified = $provider->verifyFile(
                $validated['provider_file_id'],
                (int) ($video->original_size_bytes ?? 0)
            );
        } catch (StorageException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }

        if (! $verified) {
            $video->update([
                'upload_status' => 'failed',
                'failure_reason' => 'Uploaded file verification failed.',
            ]);
            $upload->update(['status' => 'failed']);

            return response()->json(['message' => 'Uploaded file verification failed.'], 422);
        }

        DB::transaction(function () use ($video, $upload, $provider, $validated): void {
            $storageFile = StorageFile::create([
                'provider' => $provider->providerName(),
                'provider_file_id' => $validated['provider_file_id'],
                'storage_path' => $validated['storage_path'],
                'video_id' => $video->id,
                'role' => 'original',
                'content_type' => $video->mime_type ?? 'video/mp4',
                'size_bytes' => (int) ($video->original_size_bytes ?? 0),
                'verification_state' => 'verified',
                'deletion_state' => 'none',
            ]);

            $upload->update([
                'bytes_sent' => (int) ($video->original_size_bytes ?? $upload->bytes_sent),
                'status' => 'completed',
            ]);

            $video->update([
                'original_file_id' => $storageFile->id,
                'upload_status' => 'uploaded',
                'processing_status' => 'queued',
            ]);
        });

        return response()->json([
            'video' => $this->formatVideo($video->fresh()),
        ]);
    }

    private function activeMembership(WatchRoom $room, User $user): ?RoomMember
    {
        return RoomMember::where('room_id', $room->id)
            ->where('user_id', $user->id)
            ->where('is_banned', false)
            ->first();
    }

    private function canManageVideo(WatchRoom $room, Video $video, User $user): bool
    {
        if ($video->room_id !== $room->id) {
            return false;
        }

        $membership = $this->activeMembership($room, $user);

        return $membership !== null
            && in_array($membership->role, ['owner', 'host', 'moderator'], true);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatVideo(Video $v): array
    {
        return [
            'id' => $v->id,
            'room_id' => $v->room_id,
            'owner_id' => $v->owner_id,
            'source_type' => $v->source_type,
            'title' => $v->title,
            'original_filename' => $v->original_filename,
            'original_size_bytes' => $v->original_size_bytes,
            'mime_type' => $v->mime_type,
            'upload_status' => $v->upload_status,
            'processing_status' => $v->processing_status,
            'failure_reason' => $v->failure_reason,
            'created_at' => $v->created_at?->toIso8601String(),
        ];
    }
}
