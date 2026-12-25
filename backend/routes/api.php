<?php

use App\Http\Controllers\Api\AdminDashboardController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\FriendController;
use App\Http\Controllers\Api\GoogleDriveOAuthController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PlaybackController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Controllers\Api\RoomController;
use App\Http\Controllers\Api\RoomInvitationController;
use App\Http\Controllers\Api\SuperAdminController;
use App\Http\Controllers\Api\VideoCompressionController;
use App\Http\Controllers\Api\VideoDeletionController;
use App\Http\Controllers\Api\VideoStreamController;
use App\Http\Controllers\Api\VideoUploadController;
use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsureSuperAdmin;
use Illuminate\Support\Facades\Route;

Route::get('/google-drive/callback', [GoogleDriveOAuthController::class, 'callback'])->middleware('throttle:10,1');

Route::prefix('accounts')->group(function (): void {
    Route::middleware('throttle:10,1')->group(function (): void {
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/login', [AuthController::class, 'login']);
        Route::post('/quick-enter', [AuthController::class, 'quickEnter']);
        Route::post('/password/forgot', [AuthController::class, 'forgotPassword']);
        Route::post('/password/reset', [AuthController::class, 'resetPassword']);
    });

    Route::middleware(['auth:sanctum', EnsureActiveUser::class])->group(function (): void {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [ProfileController::class, 'me']);
        Route::patch('/me', [ProfileController::class, 'update']);
        Route::post('/me/avatar', [ProfileController::class, 'uploadAvatar']);
        Route::post('/me/presence', [ProfileController::class, 'updatePresence']);
        Route::post('/me/fcm-token', [ProfileController::class, 'registerFcmToken']);
        Route::get('/avatar/{user}', [ProfileController::class, 'showAvatar']);
    });
});

Route::middleware(['auth:sanctum', EnsureActiveUser::class, 'throttle:api'])->group(function (): void {
    Route::get('/users/search', [FriendController::class, 'searchUsers']);

    Route::prefix('friends')->group(function (): void {
        Route::get('/', [FriendController::class, 'index']);
        Route::get('/requests', [FriendController::class, 'requests']);
        Route::post('/requests', [FriendController::class, 'sendRequest']);
        Route::post('/requests/{friendRequest}/accept', [FriendController::class, 'accept']);
        Route::post('/requests/{friendRequest}/reject', [FriendController::class, 'reject']);
        Route::post('/requests/{friendRequest}/withdraw', [FriendController::class, 'withdraw']);
        Route::get('/blocks', [FriendController::class, 'blocks']);
        Route::post('/blocks', [FriendController::class, 'block']);
        Route::delete('/blocks/{user}', [FriendController::class, 'unblock']);
        Route::delete('/{user}', [FriendController::class, 'destroy']);
    });

    Route::prefix('rooms')->group(function (): void {
        Route::get('/', [RoomController::class, 'index']);
        Route::post('/', [RoomController::class, 'store'])->middleware('throttle:api');
        Route::post('/join', [RoomController::class, 'join'])->middleware('throttle:room-join');
        Route::get('/invitations/mine', [RoomInvitationController::class, 'mine']);
        Route::post('/invitations/{token}/accept', [RoomInvitationController::class, 'accept']);
        Route::post('/invitations/{token}/decline', [RoomInvitationController::class, 'decline']);
        Route::post('/invitations/{token}/revoke', [RoomInvitationController::class, 'revoke']);

        Route::get('/{room}', [RoomController::class, 'show']);
        Route::post('/{room}/leave', [RoomController::class, 'leave']);
        Route::post('/{room}/close', [RoomController::class, 'close']);
        Route::delete('/{room}', [RoomController::class, 'destroy']);
        Route::post('/{room}/members/{user}/kick', [RoomController::class, 'kick']);
        Route::post('/{room}/members/{user}/ban', [RoomController::class, 'ban']);
        Route::post('/{room}/members/{user}/unban', [RoomController::class, 'unban']);
        Route::patch('/{room}/members/{user}/role', [RoomController::class, 'updateRole']);
        Route::post('/{room}/invitations', [RoomInvitationController::class, 'store']);

        Route::get('/{room}/playback', [PlaybackController::class, 'show']);
        Route::post('/{room}/playback/command', [PlaybackController::class, 'command'])->middleware('throttle:playback-command');
        Route::post('/{room}/playback/heartbeat', [PlaybackController::class, 'heartbeat']);

        Route::get('/{room}/chat', [ChatController::class, 'index']);
        Route::post('/{room}/chat', [ChatController::class, 'store'])->middleware('throttle:30,1');
        Route::delete('/{room}/chat/{message}', [ChatController::class, 'destroy']);
        Route::post('/{room}/chat/{message}/reactions', [ChatController::class, 'toggleReaction']);

        Route::get('/{room}/videos', [VideoUploadController::class, 'index']);
        Route::post('/{room}/videos/upload', [VideoUploadController::class, 'uploadDirect'])->middleware('throttle:video-upload');
        Route::post('/{room}/videos/upload/init', [VideoUploadController::class, 'initUpload'])->middleware('throttle:video-upload');
        Route::post('/{room}/videos/{video}/upload/progress', [VideoUploadController::class, 'updateProgress']);
        Route::post('/{room}/videos/{video}/upload/complete', [VideoUploadController::class, 'completeUpload']);
        Route::post('/{room}/videos/{video}/upload/abort', [VideoUploadController::class, 'abortUpload']);
        Route::get('/{room}/videos/{video}/compression-status', [VideoCompressionController::class, 'status']);
        Route::post('/{room}/videos/{video}/compress', [VideoCompressionController::class, 'queue']);
        Route::post('/{room}/videos/{video}/compress/retry', [VideoCompressionController::class, 'retry']);
        Route::get('/{room}/videos/{video}/stream', [VideoStreamController::class, 'stream']);
        Route::get('/{room}/videos/{video}/stream-url', [VideoStreamController::class, 'signedUrl']);
        Route::delete('/{room}/videos/{video}', [VideoDeletionController::class, 'destroy']);
    });

    Route::prefix('notifications')->group(function (): void {
        Route::get('/', [NotificationController::class, 'index']);
        Route::post('/read-all', [NotificationController::class, 'markAllRead']);
        Route::post('/{notification}/read', [NotificationController::class, 'markRead']);
    });

    Route::prefix('admin')->middleware(EnsureAdmin::class)->group(function (): void {
        Route::get('/google-drive/connect', [GoogleDriveOAuthController::class, 'connect']);
        Route::get('/overview', [AdminDashboardController::class, 'overview']);
        Route::get('/users', [AdminDashboardController::class, 'users']);
        Route::patch('/users/{user}/status', [AdminDashboardController::class, 'updateUserStatus']);
        Route::get('/rooms', [AdminDashboardController::class, 'rooms']);
        Route::post('/rooms/{room}/close', [AdminDashboardController::class, 'closeRoom']);
        Route::get('/audit-logs', [AdminDashboardController::class, 'auditLogs']);
        Route::get('/storage-providers', [AdminDashboardController::class, 'storageProviders']);
        Route::patch('/storage-providers/{provider}', [AdminDashboardController::class, 'updateStorageProvider']);
        Route::post('/storage/prune', [AdminDashboardController::class, 'pruneStorageHistory']);
        Route::get('/deletion-jobs', [AdminDashboardController::class, 'deletionJobs']);
        Route::post('/deletion-jobs/{deletionJob}/retry', [AdminDashboardController::class, 'retryDeletionJob']);

        Route::prefix('super')->middleware(EnsureSuperAdmin::class)->group(function (): void {
            Route::get('/dashboard', [SuperAdminController::class, 'dashboard']);
            Route::get('/settings', [SuperAdminController::class, 'settings']);
            Route::patch('/settings', [SuperAdminController::class, 'updateSetting']);
            Route::get('/settings/history', [SuperAdminController::class, 'settingsHistory']);
            Route::post('/settings/history/{history}/restore', [SuperAdminController::class, 'restoreSetting']);
            Route::get('/features', [SuperAdminController::class, 'features']);
            Route::patch('/features/{key}', [SuperAdminController::class, 'updateFeature']);
            Route::get('/environment-mode', [SuperAdminController::class, 'environmentMode']);
            Route::patch('/environment-mode', [SuperAdminController::class, 'updateEnvironmentMode']);
            Route::get('/storage/health', [SuperAdminController::class, 'storageHealth']);
            Route::post('/storage/{provider}/test', [SuperAdminController::class, 'testStorageProvider']);
            Route::get('/storage/migrations', [SuperAdminController::class, 'listStorageMigrations']);
            Route::post('/storage/migrations/preview', [SuperAdminController::class, 'previewStorageMigration']);
            Route::post('/storage/migrations/execute', [SuperAdminController::class, 'executeStorageMigration']);
            Route::get('/queues', [SuperAdminController::class, 'queueStatus']);
            Route::post('/queues/retry', [SuperAdminController::class, 'retryFailedJobs']);
            Route::get('/health', [SuperAdminController::class, 'systemHealth']);
        });
    });
});
