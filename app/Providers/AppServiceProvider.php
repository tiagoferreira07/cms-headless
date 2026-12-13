<?php

namespace App\Providers;

use App\Blocks\BlockRegistry;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // The components pages are built from (app/Blocks), found once per request.
        $this->app->singleton(BlockRegistry::class);
    }

    public function boot(): void
    {
        // Public API: per API key.
        RateLimiter::for('public-api', fn (Request $request) => Limit::perMinute(config('cms.api.rate_limit'))
            ->by('key:'.($request->attributes->get('api_key')?->id ?? $request->ip())));

        // Admin login: per email and IP, against password guessing, and per IP alone, against someone
        // who tries many emails from the same address.
        RateLimiter::for('admin-login', fn (Request $request) => [
            Limit::perMinute(config('cms.admin.login_attempts_per_minute'))
                ->by(mb_strtolower(is_string($email = $request->input('email')) ? $email : '').'|'.$request->ip()),
            Limit::perMinute(config('cms.admin.login_attempts_per_ip_per_minute'))->by('ip|'.$request->ip()),
        ]);

        // "Forgot password" and "reset password": the same limits as the login, counted apart from it.
        RateLimiter::for('admin-password', fn (Request $request) => [
            Limit::perMinute(config('cms.admin.login_attempts_per_minute'))
                ->by(mb_strtolower(is_string($email = $request->input('email')) ? $email : '').'|'.$request->ip()),
            Limit::perMinute(config('cms.admin.login_attempts_per_ip_per_minute'))->by('ip|'.$request->ip()),
        ]);
    }
}
