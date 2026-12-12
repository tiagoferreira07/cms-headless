<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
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
        // Public API: per API key.
        RateLimiter::for('public-api', fn (Request $request) => Limit::perMinute(config('cms.api.rate_limit'))
            ->by('key:'.($request->attributes->get('api_key')?->id ?? $request->ip())));

        // Admin login: per email and IP, against password guessing.
        RateLimiter::for('admin-login', fn (Request $request) => Limit::perMinute(config('cms.admin.login_attempts_per_minute'))
            ->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()));
    }
}
