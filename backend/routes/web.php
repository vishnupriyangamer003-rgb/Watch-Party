<?php

use App\Http\Controllers\Api\GoogleDriveOAuthController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\Web\SuperAdminWebController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'service' => 'watch-party-api',
        'status' => 'ok',
        'author' => 'Vishnupriyan',
        'contact' => 'vishnupriyangamer003@gmail.com',
        'copyright' => '© 2026 Vishnupriyan. All rights reserved.',
    ]);
});

Route::get('/health', [HealthController::class, 'readiness'])->name('health');
Route::get('/health/live', [HealthController::class, 'liveness'])->name('health.live');
Route::get('/google/connect', [GoogleDriveOAuthController::class, 'connect'])
    ->middleware(app()->isLocal() ? [] : ['signed'])
    ->name('google.connect');

Route::prefix('super-admin')->group(function (): void {
    Route::get('/login', [SuperAdminWebController::class, 'showLogin'])->name('super-admin.login');
    Route::post('/login', [SuperAdminWebController::class, 'login'])->middleware('throttle:10,1')->name('super-admin.login.submit');
    Route::post('/logout', [SuperAdminWebController::class, 'logout'])->name('super-admin.logout');
    Route::get('/', [SuperAdminWebController::class, 'dashboard'])->name('super-admin.dashboard');
    Route::post('/environment-mode', [SuperAdminWebController::class, 'updateEnvironmentMode'])->name('super-admin.env-mode');
    Route::post('/features/{key}', [SuperAdminWebController::class, 'toggleFeature'])->name('super-admin.feature');
    Route::post('/settings', [SuperAdminWebController::class, 'updateSetting'])->name('super-admin.setting');
    Route::post('/users/{user}/toggle-status', [SuperAdminWebController::class, 'toggleUserStatus'])->name('super-admin.user-toggle');
    Route::post('/rooms/{room}/close', [SuperAdminWebController::class, 'closeRoom'])->name('super-admin.room-close');
    Route::post('/queues/retry', [SuperAdminWebController::class, 'retryQueues'])->name('super-admin.queues-retry');
    Route::post('/cache/clear', [SuperAdminWebController::class, 'clearCache'])->name('super-admin.cache-clear');
});
