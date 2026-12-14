<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\FriendController;
use App\Http\Controllers\Api\PlaybackController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\RoomController;
use App\Http\Controllers\Api\RoomInvitationController;
use Illuminate\Support\Facades\Route;

Route::prefix('accounts')->group(function (): void {
    Route::middleware('throttle:10,1')->group(function (): void {
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/login', [AuthController::class, 'login']);
        Route::post('/password/forgot', [AuthController::class, 'forgotPassword']);
        Route::post('/password/reset', [AuthController::class, 'resetPassword']);
    });

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [ProfileController::class, 'me']);
        Route::patch('/me', [ProfileController::class, 'update']);
        Route::post('/me/avatar', [ProfileController::class, 'uploadAvatar']);
        Route::post('/me/presence', [ProfileController::class, 'updatePresence']);
        Route::get('/avatar/{user}', [ProfileController::class, 'showAvatar']);
    });
});

Route::middleware('auth:sanctum')->group(function (): void {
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
        Route::post('/', [RoomController::class, 'store']);
        Route::post('/join', [RoomController::class, 'join']);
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
        Route::post('/{room}/playback/command', [PlaybackController::class, 'command']);
        Route::post('/{room}/playback/heartbeat', [PlaybackController::class, 'heartbeat']);
    });
});
