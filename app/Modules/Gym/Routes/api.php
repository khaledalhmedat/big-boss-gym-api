<?php

use App\Modules\Gym\Http\Controllers\AppointmentController;
use App\Modules\Gym\Http\Controllers\AttendanceController;
use App\Modules\Gym\Http\Controllers\BroadcastController;
use App\Modules\Gym\Http\Controllers\CoachController;
use App\Modules\Gym\Http\Controllers\DashboardController;
use App\Modules\Gym\Http\Controllers\ExerciseController;
use App\Modules\Gym\Http\Controllers\FoodController;
use App\Modules\Gym\Http\Controllers\MeController;
use App\Modules\Gym\Http\Controllers\MeTrainingController;
use App\Modules\Gym\Http\Controllers\NutritionAssignmentController;
use App\Modules\Gym\Http\Controllers\NutritionPlanController;
use App\Modules\Gym\Http\Controllers\PlanController;
use App\Modules\Gym\Http\Controllers\PlayerController;
use App\Modules\Gym\Http\Controllers\ProgramRequestController;
use App\Modules\Gym\Http\Controllers\ProgressController;
use App\Modules\Gym\Http\Controllers\SubscriptionController;
use App\Modules\Gym\Http\Controllers\TaskController;
use App\Modules\Gym\Http\Controllers\TrainingAssignmentController;
use App\Modules\Gym\Http\Controllers\TrainingProgramController;
use App\Modules\Gym\Http\Controllers\WorkoutController;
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

        // F07 — measurements and photos
        Route::get('{player}/measurements', [ProgressController::class, 'measurements'])->name('players.measurements');
        Route::post('{player}/measurements', [ProgressController::class, 'storeMeasurement'])->name('players.measurements.store');
        Route::get('{player}/photos', [ProgressController::class, 'photos'])->name('players.photos');
        Route::post('{player}/photos', [ProgressController::class, 'storePhoto'])->name('players.photos.store');

        // F08 — assigned training programs
        Route::get('{player}/training-programs', [TrainingAssignmentController::class, 'forPlayer'])->name('players.training-programs');
        Route::post('{player}/training-programs', [TrainingAssignmentController::class, 'store'])->name('players.training-programs.store');

        // F09 — workouts and progress per exercise
        Route::get('{player}/workout-sessions', [WorkoutController::class, 'forPlayer'])->name('players.workout-sessions');
        Route::get('{player}/exercises/{exercise}/progress', [WorkoutController::class, 'progress'])
            ->whereNumber('exercise')
            ->name('players.exercise-progress');

        // F10 — assigned nutrition plans
        Route::get('{player}/nutrition-plans', [NutritionAssignmentController::class, 'forPlayer'])->name('players.nutrition-plans');
        Route::post('{player}/nutrition-plans', [NutritionAssignmentController::class, 'store'])->name('players.nutrition-plans.store');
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

        // F12 — message a group of users
        Route::post('notifications/broadcast', BroadcastController::class)->name('notifications.broadcast');

        // F17 — dashboard and reports (?format=csv)
        Route::get('dashboard', [DashboardController::class, 'dashboard'])->name('dashboard');
        Route::get('reports/subscriptions', [DashboardController::class, 'subscriptions'])->name('reports.subscriptions');
        Route::get('reports/attendance', [DashboardController::class, 'attendance'])->name('reports.attendance');
        Route::get('reports/players', [DashboardController::class, 'players'])->name('reports.players');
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

    Route::middleware('role:admin,coach')->group(function () {
        // F07
        Route::get('measurements', [ProgressController::class, 'latest'])->name('measurements.latest');
        Route::delete('photos/{photo}', [ProgressController::class, 'destroyPhoto'])->whereNumber('photo')->name('photos.destroy');

        // F08 — exercise library (GET /exercises is below: players may read it too)
        Route::post('exercises', [ExerciseController::class, 'store'])->name('exercises.store');
        Route::put('exercises/{exercise}', [ExerciseController::class, 'update'])->whereNumber('exercise')->name('exercises.update');
        Route::patch('exercises/{exercise}/active', [ExerciseController::class, 'setActive'])->whereNumber('exercise')->name('exercises.active');

        // F08 — programs, days, exercises of a day
        Route::prefix('training-programs')->whereNumber('program')->group(function () {
            Route::get('/', [TrainingProgramController::class, 'index'])->name('training-programs.index');
            Route::post('/', [TrainingProgramController::class, 'store'])->name('training-programs.store');
            Route::get('{program}', [TrainingProgramController::class, 'show'])->name('training-programs.show');
            Route::put('{program}', [TrainingProgramController::class, 'update'])->name('training-programs.update');
            Route::patch('{program}/active', [TrainingProgramController::class, 'setActive'])->name('training-programs.active');
            Route::post('{program}/days', [TrainingProgramController::class, 'storeDay'])->name('training-programs.days.store');
        });
        Route::prefix('training-days/{day}')->whereNumber('day')->group(function () {
            Route::put('/', [TrainingProgramController::class, 'updateDay'])->name('training-days.update');
            Route::delete('/', [TrainingProgramController::class, 'destroyDay'])->name('training-days.destroy');
            Route::post('move', [TrainingProgramController::class, 'moveDay'])->name('training-days.move');
            Route::post('exercises', [TrainingProgramController::class, 'storeDayExercise'])->name('training-days.exercises.store');
        });
        Route::prefix('training-day-exercises/{item}')->whereNumber('item')->group(function () {
            Route::patch('/', [TrainingProgramController::class, 'updateDayExercise'])->name('training-day-exercises.update');
            Route::delete('/', [TrainingProgramController::class, 'destroyDayExercise'])->name('training-day-exercises.destroy');
            Route::post('move', [TrainingProgramController::class, 'moveDayExercise'])->name('training-day-exercises.move');
        });
        Route::patch('member-training-programs/{assignment}', [TrainingAssignmentController::class, 'update'])
            ->whereNumber('assignment')
            ->name('member-training-programs.update');

        // F09 — workout sessions
        Route::post('workout-sessions', [WorkoutController::class, 'store'])->name('workout-sessions.store');
        Route::prefix('workout-sessions/{session}')->whereNumber('session')->group(function () {
            Route::get('/', [WorkoutController::class, 'show'])->name('workout-sessions.show');
            Route::patch('/', [WorkoutController::class, 'update'])->name('workout-sessions.update');
            Route::put('performances', [WorkoutController::class, 'savePerformance'])->name('workout-sessions.performances');
        });
        Route::delete('performances/{performance}', [WorkoutController::class, 'destroyPerformance'])
            ->whereNumber('performance')
            ->name('performances.destroy');
    });

    Route::middleware('role:admin,coach')->group(function () {
        // F10 — food library
        Route::get('foods', [FoodController::class, 'index'])->name('foods.index');
        Route::post('foods', [FoodController::class, 'store'])->name('foods.store');
        Route::put('foods/{food}', [FoodController::class, 'update'])->whereNumber('food')->name('foods.update');
        Route::patch('foods/{food}/active', [FoodController::class, 'setActive'])->whereNumber('food')->name('foods.active');

        // F10 — plans, meals, foods of a meal
        Route::prefix('nutrition-plans')->whereNumber('plan')->group(function () {
            Route::get('/', [NutritionPlanController::class, 'index'])->name('nutrition-plans.index');
            Route::post('/', [NutritionPlanController::class, 'store'])->name('nutrition-plans.store');
            Route::get('{plan}', [NutritionPlanController::class, 'show'])->name('nutrition-plans.show');
            Route::put('{plan}', [NutritionPlanController::class, 'update'])->name('nutrition-plans.update');
            Route::patch('{plan}/active', [NutritionPlanController::class, 'setActive'])->name('nutrition-plans.active');
            Route::post('{plan}/meals', [NutritionPlanController::class, 'storeMeal'])->name('nutrition-plans.meals.store');
        });
        Route::prefix('nutrition-meals/{meal}')->whereNumber('meal')->group(function () {
            Route::put('/', [NutritionPlanController::class, 'updateMeal'])->name('nutrition-meals.update');
            Route::delete('/', [NutritionPlanController::class, 'destroyMeal'])->name('nutrition-meals.destroy');
            Route::post('move', [NutritionPlanController::class, 'moveMeal'])->name('nutrition-meals.move');
            Route::post('foods', [NutritionPlanController::class, 'storeMealFood'])->name('nutrition-meals.foods.store');
        });
        Route::prefix('nutrition-meal-foods/{item}')->whereNumber('item')->group(function () {
            Route::patch('/', [NutritionPlanController::class, 'updateMealFood'])->name('nutrition-meal-foods.update');
            Route::delete('/', [NutritionPlanController::class, 'destroyMealFood'])->name('nutrition-meal-foods.destroy');
        });
        Route::get('member-nutrition', [NutritionAssignmentController::class, 'overview'])->name('member-nutrition.index');
        Route::patch('member-nutrition-plans/{assignment}', [NutritionAssignmentController::class, 'update'])
            ->whereNumber('assignment')
            ->name('member-nutrition-plans.update');

        // F11 — handling program requests
        Route::get('program-requests', [ProgramRequestController::class, 'index'])->name('program-requests.index');
        Route::post('program-requests/{programRequest}/reject', [ProgramRequestController::class, 'reject'])
            ->whereNumber('programRequest')
            ->name('program-requests.reject');
    });

    // F08 — the exercise library; players see active exercises only (self-training)
    Route::get('exercises', [ExerciseController::class, 'index'])
        ->middleware('role:admin,coach,player')
        ->name('exercises.index');

    // F11 — players ask for programs and follow their own requests
    Route::middleware('role:player')->group(function () {
        Route::post('program-requests', [ProgramRequestController::class, 'store'])->name('program-requests.store');
        Route::get('me/program-requests', [ProgramRequestController::class, 'mine'])->name('me.program-requests');
    });

    // F13 — the player app: own data only, players only (any other role → 403)
    Route::middleware('role:player')->prefix('me')->name('me.')->group(function () {
        Route::get('home', [MeController::class, 'home'])->name('home');
        Route::get('subscription', [MeController::class, 'subscription'])->name('subscription');
        Route::get('attendance', [MeController::class, 'attendance'])->name('attendance');
        Route::get('measurements', [MeController::class, 'measurements'])->name('measurements');
        Route::get('photos', [MeController::class, 'photos'])->name('photos');
        Route::get('training-program', [MeController::class, 'trainingProgram'])->name('training-program');
        Route::get('workout-sessions', [MeController::class, 'workoutSessions'])->name('workout-sessions');
        Route::get('workout-sessions/{session}', [MeController::class, 'workoutSession'])->whereNumber('session')->name('workout-session');
        Route::get('exercises/{exercise}/progress', [MeController::class, 'progress'])->whereNumber('exercise')->name('exercise-progress');
        Route::get('nutrition-plan', [MeController::class, 'nutritionPlan'])->name('nutrition-plan');
        Route::get('appointments', [MeController::class, 'appointments'])->name('appointments');

        // Self-training: the player's own program and workout log (policies guard ownership)
        Route::post('training-programs', [MeTrainingController::class, 'storeProgram'])->name('training-programs.store');
        Route::post('training-programs/{program}/days', [MeTrainingController::class, 'storeDay'])->whereNumber('program')->name('training-programs.days.store');
        Route::delete('training-days/{day}', [MeTrainingController::class, 'destroyDay'])->whereNumber('day')->name('training-days.destroy');
        Route::post('training-days/{day}/exercises', [MeTrainingController::class, 'storeDayExercise'])->whereNumber('day')->name('training-days.exercises.store');
        Route::patch('training-day-exercises/{item}', [MeTrainingController::class, 'updateDayExercise'])->whereNumber('item')->name('training-day-exercises.update');
        Route::delete('training-day-exercises/{item}', [MeTrainingController::class, 'destroyDayExercise'])->whereNumber('item')->name('training-day-exercises.destroy');
        Route::post('workout-sessions', [MeTrainingController::class, 'storeSession'])->name('workout-sessions.store');
        Route::patch('workout-sessions/{session}', [MeTrainingController::class, 'updateSession'])->whereNumber('session')->name('workout-sessions.update');
        Route::put('workout-sessions/{session}/performances', [MeTrainingController::class, 'savePerformance'])->whereNumber('session')->name('workout-sessions.performances');
        Route::delete('performances/{performance}', [MeTrainingController::class, 'destroyPerformance'])->whereNumber('performance')->name('performances.destroy');
    });
    Route::get('program-requests/{programRequest}', [ProgramRequestController::class, 'show'])
        ->whereNumber('programRequest')
        ->middleware('role:admin,coach,player')
        ->name('program-requests.show');
});
