<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        RateLimiter::for('wa-crm-sender', function () {
            $perMinute = (int) config('correspondence.wa_crm.rate_limit_per_minute', 15);
            return Limit::perMinute(max(1, min(20, $perMinute)))->by('wa-crm-global');
        });
    }
}
