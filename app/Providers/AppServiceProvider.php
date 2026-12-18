<?php

namespace App\Providers;

use App\Blocks\BlockRegistry;
use App\Models\User;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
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

        // OpenAPI of the public API (Scramble, config/scramble.php): /docs/api and /docs/api.json. Open on a local
        // machine; elsewhere only to a super admin signed in to the panel. Every request needs an API key.
        Gate::define('viewApiDocs', fn (?User $user = null): bool => (bool) $user?->is_super_admin);
        Scramble::configure()->withDocumentTransformers(function (OpenApi $openApi): void {
            $openApi->secure(SecurityScheme::http('bearer'));
        });
    }
}
