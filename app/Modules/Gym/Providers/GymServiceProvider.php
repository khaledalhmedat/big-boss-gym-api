<?php

namespace App\Modules\Gym\Providers;

use App\Modules\Core\Contracts\PlayerIdResolver;
use App\Modules\Core\Events\AccountActivated;
use App\Modules\Core\Models\User;
use App\Modules\Gym\Console\ExpireSubscriptions;
use App\Modules\Gym\Console\RemindSubscriptions;
use App\Modules\Gym\Listeners\MarkMemberAccountActive;
use App\Modules\Gym\Listeners\SendGymNotifications;
use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Models\TrainingProgram;
use App\Modules\Gym\Models\WorkoutSession;
use App\Modules\Gym\Policies\TrainingProgramPolicy;
use App\Modules\Gym\Policies\WorkoutSessionPolicy;
use App\Modules\Gym\Services\MemberPlayerIdResolver;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class GymServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PlayerIdResolver::class, MemberPlayerIdResolver::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ExpireSubscriptions::class, RemindSubscriptions::class]);
        }

        Event::listen(AccountActivated::class, MarkMemberAccountActive::class);
        Event::subscribe(SendGymNotifications::class);

        // Self-training under /me: players manage only what is theirs.
        Gate::policy(TrainingProgram::class, TrainingProgramPolicy::class);
        Gate::policy(WorkoutSession::class, WorkoutSessionPolicy::class);

        // A player's name and phone live in users and in members: keep them equal,
        // whoever changes them (the admin, a coach, or the player via PUT /me).
        User::updated(function (User $user) {
            if ($user->wasChanged(['name', 'phone'])) {
                Member::query()->where('user_id', $user->id)->update([
                    'name' => $user->name,
                    'phone' => $user->phone,
                ]);
            }
        });
    }
}
