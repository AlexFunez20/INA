<?php

namespace App\Providers;

use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (str_starts_with(config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Sanctum::authenticateAccessTokensUsing(
            fn (PersonalAccessToken $token, bool $valid) => $valid && (
                $token->expires_at !== null
                || $token->created_at->gt(now()->subMinutes(config('sanctum.idle_expiration')))
            ),
        );
    }
}
