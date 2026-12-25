<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RoomMember;
use App\Models\ScheduledStream;
use App\Models\StorageFile;
use App\Models\User;
use App\Models\Video;
use App\Models\VideoUpload;
use App\Models\WatchRoom;
use App\Services\NotificationService;
use App\Services\Playback\PlaybackStateService;
use App\Services\Storage\BackblazeB2Storage;
use App\Services\Storage\GoogleDriveStorage;
use App\Services\Storage\StorageException;
use App\Services\Storage\StorageFactory;
use Carbon\Carbon;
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
        private readonly PlaybackStateService $playback,
        private readonly NotificationService $notifications,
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

    public function uploadDirect(Request $request, WatchRoom $room): JsonResponse
    {
        $user = $request->user();
        $membership = $this->activeMembership($room, $user);

        if (! $membership || ! in_array($membership->role, ['owner', 'host', 'moderator'], true)) {
            return response()->json(['message' => 'Only room owner, host, or moderator can upload videos.'], 403);
        }

        if ($room->status !== 'active') {
            return response()->json(['message' => 'Room is closed.'], 410);
        }

        $maxBytes = (int) config('watchparty.max_upload_size_bytes', 2147483648);
        $quotaBytes = (int) config('watchparty.storage_user_quota_bytes', 5368709120);

        $validated = $request->validate([
            'video' => ['required', 'file'],
            'title' => ['nullable', 'string', 'min:1', 'max:200'],
            'auto_play' => ['nullable', 'boolean'],
            'scheduled_start_at' => ['nullable', 'date'],
        ]);

        $file = $request->file('video');
        if (! $file || ! $file->isValid()) {
            return response()->json(['message' => 'Invalid video file upload.'], 422);
        }

        $originalName = $file->getClientOriginalName() ?: 'video.mp4';
        $safeOriginalName = $this->utf8Basename($originalName);
        $ext = strtolower((string) preg_replace('/^.*\./u', '', $safeOriginalName));
        if ($ext === strtolower($safeOriginalName) || ! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            return response()->json(['message' => 'Unsupported video file extension.'], 422);
        }

        $sizeBytes = (int) $file->getSize();
        if ($sizeBytes <= 0 || $sizeBytes > $maxBytes) {
            return response()->json(['message' => 'Video file size is out of allowed bounds.'], 422);
        }

        $usedBytes = (int) Video::where('owner_id', $user->id)
            ->whereNull('deleted_at')
            ->sum('original_size_bytes');

        if (($usedBytes + $sizeBytes) > $quotaBytes) {
            return response()->json(['message' => 'User storage quota exceeded.'], 422);
        }

        $mimeType = $file->getMimeType() ?: 'video/mp4';
        if (! in_array($mimeType, self::ALLOWED_MIME_TYPES, true)) {
            $mimeType = match ($ext) {
                'webm' => 'video/webm',
                'mkv' => 'video/x-matroska',
                'mov' => 'video/quicktime',
                default => 'video/mp4',
            };
        }

        $storagePath = 'WatchParty/originals/'.Str::uuid()->toString().".{$ext}";

        try {
            $provider = $this->storageFactory->activeProvider();
            if ($provider instanceof GoogleDriveStorage) {
                $folderId = $provider->ensureRoomFolder($room);
                $stored = $provider->uploadProcessedFile($file->getRealPath(), $storagePath, $mimeType, $folderId);
            } else {
                $stored = $provider->uploadProcessedFile($file->getRealPath(), $storagePath, $mimeType);
            }
        } catch (StorageException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }

        $title = trim((string) ($validated['title'] ?? ''));
        if ($title === '') {
            $title = trim((string) preg_replace('/\.[^.]+$/u', '', $safeOriginalName)) ?: 'Room Video';
        }

        $video = DB::transaction(function () use ($user, $room, $title, $safeOriginalName, $sizeBytes, $mimeType, $provider, $stored, $storagePath): Video {
            $video = Video::create([
                'owner_id' => $user->id,
                'room_id' => $room->id,
                'source_type' => 'upload',
                'title' => $title,
                'original_filename' => mb_substr($safeOriginalName, 0, 500, 'UTF-8'),
                'original_size_bytes' => $sizeBytes,
                'mime_type' => $mimeType,
                'visibility' => 'room',
                'upload_status' => 'uploaded',
                'processing_status' => 'ready',
            ]);

            $storageFile = StorageFile::create([
                'provider' => $provider->providerName(),
                'provider_file_id' => $stored['provider_file_id'],
                'storage_path' => $storagePath,
                'video_id' => $video->id,
                'role' => 'original',
                'content_type' => $mimeType,
                'size_bytes' => (int) ($stored['size_bytes'] ?? $sizeBytes),
                'verification_state' => 'verified',
                'deletion_state' => 'none',
            ]);

            $video->update(['original_file_id' => $storageFile->id]);

            return $video->fresh();
        });

        $scheduledAt = ! empty($validated['scheduled_start_at'])
            ? Carbon::parse($validated['scheduled_start_at'])
            : null;
        $autoPlay = array_key_exists('auto_play', $validated) ? (bool) $validated['auto_play'] : true;

        if ($scheduledAt !== null && $scheduledAt->isFuture()) {
            $room->update([
                'scheduled_video_id' => $video->id,
                'scheduled_start_at' => $scheduledAt,
            ]);
            ScheduledStream::create([
                'room_id' => $room->id,
                'video_id' => $video->id,
                'created_by' => $user->id,
                'scheduled_start_at' => $scheduledAt,
                'timezone' => 'UTC',
                'status' => 'scheduled',
            ]);
            $playbackState = $this->playback->getState($room->fresh());
        } else {
            $result = $this->playback->applyCommand($room, $user, 'change_video', [
                'video_id' => $video->id,
                'auto_play' => $autoPlay,
            ]);
            $playbackState = $result['state'];
            if ($autoPlay) {
                $this->notifications->notifyRoomStreamStarted($room, $video->id, $user->id);
            }
        }

        return response()->json([
            'video' => $this->formatVideo($video),
            'playback' => $playbackState,
        ], 201);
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

        $safeFilename = $this->utf8Basename($validated['filename']);
        $ext = strtolower((string) preg_replace('/^.*\./u', '', $safeFilename));
        if ($ext === strtolower($safeFilename) || ! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            return response()->json(['message' => 'Unsupported video file extension.'], 422);
        }

        $usedBytes = (int) Video::where('owner_id', $user->id)
            ->whereNull('deleted_at')
            ->sum('original_size_bytes');

        if (($usedBytes + (int) $validated['size_bytes']) > $quotaBytes) {
            return response()->json(['message' => 'User storage quota exceeded.'], 422);
        }

        $multipart = null;
        try {
            $provider = $this->storageFactory->activeProvider();
            $storagePath = 'WatchParty/originals/'.Str::uuid()->toString().".{$ext}";
            $sizeBytes = (int) $validated['size_bytes'];
            $partSizeBytes = 16 * 1024 * 1024; // 16 MB balanced mobile parts
            $multipartThreshold = 20 * 1024 * 1024; // 20 MB

            if ($provider instanceof BackblazeB2Storage && $sizeBytes >= $multipartThreshold) {
                $uploadId = $provider->createMultipartUpload($storagePath, $validated['mime_type']);
                $partCount = (int) ceil($sizeBytes / $partSizeBytes);
                $multipart = [
                    'upload_id' => $uploadId,
                    'part_size_bytes' => $partSizeBytes,
                    'parts' => $provider->createPresignedPartUrls($storagePath, $uploadId, $partCount, 7200),
                ];
                $resumableUri = "b2-multipart:{$uploadId}";
            } else {
                $resumableUri = $provider->initResumableUpload(
                    $storagePath,
                    $validated['mime_type'],
                    $sizeBytes
                );
            }
        } catch (StorageException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }

        [$video, $upload] = DB::transaction(function () use ($validated, $safeFilename, $user, $room, $resumableUri): array {
            $video = Video::create([
                'owner_id' => $user->id,
                'room_id' => $room->id,
                'source_type' => 'upload',
                'title' => $validated['title'],
                'original_filename' => mb_substr($safeFilename, 0, 500, 'UTF-8'),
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
                'storage_path' => $storagePath,
                ...(in_array($provider->providerName(), ['r2', 'b2'], true) && $multipart === null
                    ? ['upload_url' => $resumableUri]
                    : []),
                ...($multipart !== null ? ['multipart' => $multipart] : []),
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
            'upload_id' => ['nullable', 'string', 'max:256'],
            'parts' => ['nullable', 'array', 'min:1'],
            'parts.*.part_number' => ['required_with:parts', 'integer', 'min:1'],
            'parts.*.etag' => ['required_with:parts', 'string', 'max:128'],
            'auto_play' => ['nullable', 'boolean'],
            'scheduled_start_at' => ['nullable', 'date'],
        ]);

        try {
            $provider = $this->storageFactory->activeProvider();
            if ($provider instanceof BackblazeB2Storage && ! empty($validated['upload_id']) && ! empty($validated['parts'])) {
                $provider->completeMultipartUpload(
                    $validated['provider_file_id'],
                    (string) $validated['upload_id'],
                    $validated['parts']
                );
            }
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

            $isDirectReady = in_array($provider->providerName(), ['r2', 'b2', 'local'], true);
            $video->update([
                'original_file_id' => $storageFile->id,
                'upload_status' => 'uploaded',
                'processing_status' => $isDirectReady ? 'ready' : 'queued',
            ]);
        });

        $playbackState = null;
        if (! empty($validated['scheduled_start_at'])) {
            $scheduledAt = Carbon::parse($validated['scheduled_start_at']);
            if ($scheduledAt->isFuture()) {
                $room->update([
                    'scheduled_video_id' => $video->id,
                    'scheduled_start_at' => $scheduledAt,
                ]);
                ScheduledStream::create([
                    'room_id' => $room->id,
                    'video_id' => $video->id,
                    'created_by' => $request->user()->id,
                    'scheduled_start_at' => $scheduledAt,
                    'timezone' => 'UTC',
                    'status' => 'scheduled',
                ]);
                $playbackState = $this->playback->getState($room->fresh());
            }
        } elseif (! empty($validated['auto_play'])) {
            $result = $this->playback->applyCommand($room, $request->user(), 'change_video', [
                'video_id' => $video->id,
                'auto_play' => true,
            ]);
            $playbackState = $result['state'];
            $this->notifications->notifyRoomStreamStarted($room, $video->id, $request->user()->id);
        }

        return response()->json([
            'video' => $this->formatVideo($video->fresh()),
            ...($playbackState !== null ? ['playback' => $playbackState] : []),
        ]);
    }

    public function abortUpload(Request $request, WatchRoom $room, Video $video): JsonResponse
    {
        if (! $this->canManageVideo($room, $video, $request->user())) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'storage_path' => ['nullable', 'string', 'max:500'],
            'upload_id' => ['nullable', 'string', 'max:256'],
        ]);

        $upload = VideoUpload::where('video_id', $video->id)
            ->where('status', 'active')
            ->latest('id')
            ->first();

        try {
            $provider = $this->storageFactory->activeProvider();
            $uploadId = $validated['upload_id'] ?? null;
            if (! $uploadId && $upload && str_starts_with((string) $upload->resumable_uri, 'b2-multipart:')) {
                $uploadId = substr((string) $upload->resumable_uri, strlen('b2-multipart:'));
            }
            if ($provider instanceof BackblazeB2Storage && ! empty($uploadId) && ! empty($validated['storage_path'])) {
                $provider->abortMultipartUpload((string) $validated['storage_path'], (string) $uploadId);
            }
        } catch (StorageException) {
            // Best-effort remote abort.
        }

        if ($upload) {
            $upload->update(['status' => 'aborted']);
        }
        if ($video->upload_status === 'uploading') {
            $video->update([
                'upload_status' => 'failed',
                'failure_reason' => 'Upload cancelled by user.',
            ]);
        }

        return response()->json(['status' => 'aborted']);
    }

    private function utf8Basename(string $path): string
    {
        $stripped = (string) preg_replace('/^.*[\\\\\/]/u', '', trim($path));

        return $stripped !== '' ? $stripped : 'video.mp4';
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
