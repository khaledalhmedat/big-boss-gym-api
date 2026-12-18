<?php

use App\Modules\Gym\Http\Controllers\CoachController;
use App\Modules\Gym\Http\Controllers\PlayerController;
use Illuminate\Support\Facades\Route;

/*
| Gym module. Mounted under /api/v1 by routes/api.php.
*/

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    // F02 — coaches (admin only)
    Route::middleware('role:admin')->prefix('coaches')->whereNumber('coach')->group(function () {
        Route::get('/', [CoachController::class, 'index'])->name('coaches.index');
        Route::post('/', [CoachController::class, 'store'])->name('coaches.store');
        Route::get('{coach}', [CoachController::class, 'show'])->name('coaches.show');
        Route::put('{coach}', [CoachController::class, 'update'])->name('coaches.update');
        Route::patch('{coach}/status', [CoachController::class, 'updateStatus'])->name('coaches.status');
        Route::post('{coach}/activation-code', [CoachController::class, 'regenerateActivationCode'])->name('coaches.activation-code');
        Route::post('{coach}/reassign-players', [CoachController::class, 'reassignPlayers'])->name('coaches.reassign-players');
    });

    Route::get('lookups/coaches', [CoachController::class, 'lookup'])
        ->middleware('role:admin,coach')
        ->name('lookups.coaches');

    // F03 — players (admins and coaches; the status is admin only)
    Route::middleware('role:admin,coach')->prefix('players')->whereNumber('player')->group(function () {
        Route::get('/', [PlayerController::class, 'index'])->name('players.index');
        Route::post('/', [PlayerController::class, 'store'])->name('players.store');
        Route::get('{player}', [PlayerController::class, 'show'])->name('players.show');
        Route::put('{player}', [PlayerController::class, 'update'])->name('players.update');
        Route::patch('{player}/status', [PlayerController::class, 'updateStatus'])
            ->middleware('role:admin')
            ->name('players.status');
        Route::post('{player}/activation-code', [PlayerController::class, 'regenerateActivationCode'])->name('players.activation-code');
        Route::delete('{player}/activation-code', [PlayerController::class, 'revokeActivationCode'])->name('players.activation-code.revoke');
        Route::get('{player}/timeline', [PlayerController::class, 'timeline'])->name('players.timeline');
    });
});
