<?php

use App\Modules\Core\Http\Controllers\AccountController;
use App\Modules\Core\Http\Controllers\AuthController;
use App\Modules\Core\Http\Controllers\DeviceTokenController;
use App\Modules\Core\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Route;

/*
| F01 — Login & accounts. Mounted under /api/v1 by routes/api.php.
*/

Route::prefix('auth')->middleware('throttle:auth')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->name('auth.login');
    Route::post('register', [AuthController::class, 'register'])->name('auth.register');
    Route::post('activate', [AuthController::class, 'activate'])->name('auth.activate');
});

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

    Route::get('me', [AccountController::class, 'show'])->name('me.show');
    Route::put('me', [AccountController::class, 'update'])->name('me.update');
    Route::put('me/password', [AccountController::class, 'updatePassword'])->name('me.password');

    Route::post('device-tokens', [DeviceTokenController::class, 'store'])->name('device-tokens.store');
    Route::delete('device-tokens/{token}', [DeviceTokenController::class, 'destroy'])
        ->where('token', '[^/]+')
        ->name('device-tokens.destroy');

    // F12 — the user's own notifications
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread-count');
    Route::patch('notifications/{notification}/read', [NotificationController::class, 'markRead'])
        ->whereNumber('notification')
        ->name('notifications.read');
    Route::post('notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
});
