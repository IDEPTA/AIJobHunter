<?php

namespace App\Providers;

use App\Jobs\SendTelegramVacancy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;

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
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        RateLimiter::for('telegram-digests', fn (SendTelegramVacancy $job) => Limit::perSecond(1)->by($job->userId));
        Passport::authorizationView('mcp.authorize');
        Passport::tokensCan(['mcp:use' => 'Читать свой профиль и сохранять подходящие вакансии.']);
        Passport::tokensExpireIn(now()->addHours(1));
        Passport::refreshTokensExpireIn(now()->addDays(30));
    }
}
