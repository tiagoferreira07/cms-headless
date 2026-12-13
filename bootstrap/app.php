<?php

use App\Http\Controllers\ContactFormController;
use App\Http\Middleware\SecurityHeaders;
use App\Support\ErrorMessages;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // The admin panel (same domain) signs in with a session cookie instead of a token.
        $middleware->statefulApi();

        // On every response (site, API, admin panel and error pages), so it runs as global middleware.
        $middleware->append(SecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $wantsJson = fn (Request $request) => $request->is('api/*') || $request->expectsJson();
        $exceptions->shouldRenderJsonWhen($wantsJson);

        // JSON errors (panel, public API, contact form) carry a "message" in Portuguese (App\Support\ErrorMessages).
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($wantsJson) {
            // A visitor who left the page open until the session expired: back to the form, with what they wrote,
            // instead of Laravel's "Page expired" screen.
            if ($e->getStatusCode() === 419 && $request->is('formularios/*') && ! $request->expectsJson()) {
                return ContactFormController::backWithFormError($request, 'A página esteve aberta muito tempo e o envio expirou. Envie outra vez.');
            }

            if (! $wantsJson($request)) {
                return null;
            }

            return response()->json(['message' => ErrorMessages::forHttpException($e)], $e->getStatusCode(), $e->getHeaders());
        });

        $exceptions->render(fn (AuthenticationException $e, Request $request) => $wantsJson($request)
            ? response()->json(['message' => ErrorMessages::BY_STATUS[401]], 401)
            : null);
    })
    ->booted(function (): void {
        // TRUSTED_PROXIES (config/cms.php). Read here, once the app has booted: withMiddleware runs before the
        // .env is loaded, so $middleware->trustProxies(env(...)) would never see it. Same call as trustProxies().
        if ($proxies = config('cms.trusted_proxies')) {
            TrustProxies::at($proxies);
        }
    })->create();
