<?php

use App\Http\Controllers\Api\GoogleDriveOAuthController;
use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'service' => 'watch-party-api',
        'status' => 'ok',
    ]);
});

Route::get('/health', [HealthController::class, 'readiness'])->name('health');
Route::get('/health/live', [HealthController::class, 'liveness'])->name('health.live');
Route::get('/google/connect', [GoogleDriveOAuthController::class, 'connect'])
    ->middleware(app()->isLocal() ? [] : ['signed'])
    ->name('google.connect');
