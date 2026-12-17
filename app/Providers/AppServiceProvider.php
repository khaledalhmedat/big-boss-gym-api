<?php

namespace App\Providers;

use App\Support\Http\Resources\ApiResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Catch N+1 queries and silently discarded attributes during development and tests.
        Model::preventLazyLoading(! $this->app->isProduction());
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        // Every password in the system: at least 8 characters with letters and numbers.
        Password::defaults(fn () => Password::min(8)->letters()->numbers());

        // Single objects are wrapped in { data: {...} } (Laravel's default), stated explicitly.
        ApiResource::wrap('data');
    }
}
