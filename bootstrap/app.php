<?php

use App\Http\Controllers\ContactFormController;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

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
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // A visitor who left the page open until the session expired: back to the form, with what they wrote,
        // instead of Laravel's "Page expired" screen.
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() === 419 && $request->is('formularios/*') && ! $request->expectsJson()) {
                return ContactFormController::backWithFormError($request, 'A página esteve aberta muito tempo e o envio expirou. Envie outra vez.');
            }

            return null;
        });
    })->create();
