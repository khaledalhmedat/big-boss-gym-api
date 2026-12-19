<?php

use App\Modules\Gym\Http\Controllers\AppointmentController;
use App\Modules\Gym\Http\Controllers\AttendanceController;
use App\Modules\Gym\Http\Controllers\CoachController;
use App\Modules\Gym\Http\Controllers\PlanController;
use App\Modules\Gym\Http\Controllers\PlayerController;
use App\Modules\Gym\Http\Controllers\SubscriptionController;
use App\Modules\Gym\Http\Controllers\TaskController;
use Illuminate\Support\Facades\Route;

/*
| Gym module. Mounted under /api/v1 by routes/api.php.
| Roles: role:admin = A, role:admin,coach = A,C (see the backend spec v2).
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

    Route::middleware('role:admin,coach')->group(function () {
        Route::get('lookups/coaches', [CoachController::class, 'lookup'])->name('lookups.coaches');
        Route::get('lookups/staff', [TaskController::class, 'staff'])->name('lookups.staff');
    });

    // F03 — players (admins and coaches; a new activation code is admin only)
    Route::middleware('role:admin,coach')->prefix('players')->whereNumber('player')->group(function () {
        Route::get('/', [PlayerController::class, 'index'])->name('players.index');
        Route::post('/', [PlayerController::class, 'store'])->name('players.store');
        Route::get('{player}', [PlayerController::class, 'show'])->name('players.show');
        Route::put('{player}', [PlayerController::class, 'update'])->name('players.update');
        Route::patch('{player}/status', [PlayerController::class, 'updateStatus'])->name('players.status');
        Route::post('{player}/activation-code', [PlayerController::class, 'regenerateActivationCode'])
            ->middleware('role:admin')
            ->name('players.activation-code');
        Route::delete('{player}/activation-code', [PlayerController::class, 'revokeActivationCode'])->name('players.activation-code.revoke');
        Route::get('{player}/timeline', [PlayerController::class, 'timeline'])->name('players.timeline');

        // F04 — a player's subscriptions (coaches see them without amounts) and payments (admin)
        Route::get('{player}/subscriptions', [SubscriptionController::class, 'forPlayer'])->name('players.subscriptions');
        Route::get('{player}/payments', [SubscriptionController::class, 'paymentsForPlayer'])
            ->middleware('role:admin')
            ->name('players.payments');

        // F05, F06
        Route::get('{player}/attendance', [AttendanceController::class, 'forPlayer'])->name('players.attendance');
        Route::get('{player}/appointments', [AppointmentController::class, 'forPlayer'])->name('players.appointments');
    });

    // F04 — a player may read their own subscription status
    Route::get('players/{player}/subscription-status', [SubscriptionController::class, 'statusForPlayer'])
        ->whereNumber('player')
        ->middleware('role:admin,coach,player')
        ->name('players.subscription-status');

    // F04 — plans, subscriptions, payments (admin only)
    Route::middleware('role:admin')->group(function () {
        Route::get('plans', [PlanController::class, 'index'])->name('plans.index');
        Route::post('plans', [PlanController::class, 'store'])->name('plans.store');
        Route::put('plans/{plan}', [PlanController::class, 'update'])->whereNumber('plan')->name('plans.update');

        Route::get('subscriptions', [SubscriptionController::class, 'index'])->name('subscriptions.index');
        // These take money too: Idempotency-Key is honoured when the app sends it.
        Route::post('subscriptions', [SubscriptionController::class, 'store'])
            ->middleware('idempotent:optional')
            ->name('subscriptions.store');
        Route::post('subscriptions/renew', [SubscriptionController::class, 'renew'])
            ->middleware('idempotent:optional')
            ->name('subscriptions.renew');
        Route::patch('subscriptions/{subscription}/status', [SubscriptionController::class, 'updateStatus'])
            ->whereNumber('subscription')
            ->name('subscriptions.status');
        Route::post('subscriptions/{subscription}/payments', [SubscriptionController::class, 'addPayment'])
            ->whereNumber('subscription')
            ->middleware('idempotent')
            ->name('subscriptions.payments');

        Route::get('payments', [SubscriptionController::class, 'payments'])->name('payments.index');
    });

    Route::middleware('role:admin,coach')->group(function () {
        // F05 — attendance
        Route::post('attendance', [AttendanceController::class, 'store'])->name('attendance.store');
        Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance.index');

        // F06 — appointments
        Route::get('appointments', [AppointmentController::class, 'index'])->name('appointments.index');
        Route::post('appointments', [AppointmentController::class, 'store'])->name('appointments.store');
        Route::put('appointments/{appointment}', [AppointmentController::class, 'update'])->whereNumber('appointment')->name('appointments.update');
        Route::patch('appointments/{appointment}/status', [AppointmentController::class, 'updateStatus'])->whereNumber('appointment')->name('appointments.status');

        // F18 — tasks
        Route::get('tasks', [TaskController::class, 'index'])->name('tasks.index');
        Route::post('tasks', [TaskController::class, 'store'])->name('tasks.store');
        Route::put('tasks/{task}', [TaskController::class, 'update'])->whereNumber('task')->name('tasks.update');
        Route::patch('tasks/{task}/status', [TaskController::class, 'updateStatus'])->whereNumber('task')->name('tasks.status');
    });
});
