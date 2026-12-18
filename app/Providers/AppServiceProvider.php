<?php

namespace App\Providers;

use App\Blocks\BlockRegistry;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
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

        // OpenAPI of the public API (Scramble, config/scramble.php), committed in docs/openapi.json. The page
        // /docs/api loads its viewer from a CDN, so it opens only on a local machine (Scramble lets APP_ENV=local
        // through before asking this gate): never on a server, where it would run beside the panel's session.
        Gate::define('viewApiDocs', fn (): bool => false);
        Scramble::configure()->withDocumentTransformers(function (OpenApi $openApi): void {
            // The key goes in one header or the other (AuthenticateApiKey).
            $openApi->secure(SecurityScheme::http('bearer')->as('chave_bearer')->setDescription('A chave de API em `Authorization: Bearer <chave>`.'));
            $openApi->secure(SecurityScheme::apiKey('header', 'X-Api-Key')->as('chave_header')->setDescription('A chave de API em `X-Api-Key: <chave>`.'));

            $message = Schema::fromType((new ObjectType)->addProperty('message', new StringType)->setRequired(['message']));
            foreach ($openApi->paths as $path) {
                foreach ($path->operations as $operation) {
                    foreach ([401 => 'Falta a chave de API, ou não é válida.', 403 => 'A chave não tem a habilidade `read`.', 429 => 'Pedidos a mais com esta chave num minuto.'] as $status => $description) {
                        $operation->addResponse(Response::make($status)->setDescription($description)->setContent('application/json', $message));
                    }
                    foreach ($operation->parameters as $parameter) {
                        // filter[campo]=valor and filter[campo][gte]=2025, as clients should build it.
                        if ($parameter->name === 'filter') {
                            $parameter->setStyle('deepObject')->setExplode(true);
                        }
                    }
                }
            }

            // Models the analysis met but no answer uses (the responses above are written out).
            $used = json_encode(array_map(fn ($path) => $path->toArray(), $openApi->paths), JSON_UNESCAPED_SLASHES);
            foreach (array_keys($openApi->components->schemas) as $name) {
                if (! str_contains((string) $used, '#/components/schemas/'.$name.'"')) {
                    unset($openApi->components->schemas[$name]);
                }
            }
        });
    }
}
