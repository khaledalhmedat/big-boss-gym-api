<?php

namespace App\Modules\Core\Providers;

use App\Modules\Core\Contracts\ActivationCodeGenerator;
use App\Modules\Core\Contracts\NullPlayerIdResolver;
use App\Modules\Core\Contracts\PlayerIdResolver;
use App\Modules\Core\Repositories\Contracts\ActivationCodeRepositoryInterface;
use App\Modules\Core\Repositories\Contracts\DeviceTokenRepositoryInterface;
use App\Modules\Core\Repositories\Contracts\UserRepositoryInterface;
use App\Modules\Core\Repositories\Eloquent\ActivationCodeRepository;
use App\Modules\Core\Repositories\Eloquent\DeviceTokenRepository;
use App\Modules\Core\Repositories\Eloquent\UserRepository;
use App\Modules\Core\Services\RandomActivationCodeGenerator;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class CoreServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        UserRepositoryInterface::class => UserRepository::class,
        DeviceTokenRepositoryInterface::class => DeviceTokenRepository::class,
        ActivationCodeRepositoryInterface::class => ActivationCodeRepository::class,
    ];

    public function register(): void
    {
        $this->app->bind(ActivationCodeGenerator::class, fn () => new RandomActivationCodeGenerator(
            (int) config('api.activation.length'),
        ));

        // Replaced by the Gym module once players exist (F03).
        $this->app->bindIf(PlayerIdResolver::class, NullPlayerIdResolver::class);
    }

    public function boot(): void
    {
        // Brute-force shield for the unauthenticated auth endpoints, on top of the
        // per-account lockouts enforced by the services.
        RateLimiter::for('auth', function (Request $request) {
            $phone = (string) $request->input('phone', '');

            return [
                Limit::perMinute((int) config('api.auth.ip_rate_per_minute'))->by('auth-ip:'.$request->ip()),
                Limit::perMinute((int) config('api.auth.phone_rate_per_minute'))->by('auth-phone:'.$request->ip().'|'.$phone),
            ];
        });
    }
}
