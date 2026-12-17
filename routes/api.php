<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\Api\V1\ContentController;
use App\Http\Controllers\Api\V1\SiteController;
use App\Http\Controllers\PreviewController;
use App\Http\Middleware\AuthenticateApiKey;
use Illuminate\Support\Facades\Route;

/*
| Public API (read only) — for the sites' frontends. Authenticated by API key.
*/
Route::prefix('v1')->middleware([AuthenticateApiKey::class, 'throttle:public-api'])->group(function () {
    Route::get('collections', [ContentController::class, 'collections']);
    Route::get('content/{handle}', [ContentController::class, 'index']);
    Route::get('content/{handle}/{idOrSlug}', [ContentController::class, 'show']);
    Route::get('pages', [SiteController::class, 'pages']);
    Route::get('menus/{handle}', [SiteController::class, 'menu']);
    Route::get('settings', [SiteController::class, 'settings']);
});

/*
| Admin API — used by the admin panel. Authenticated by a Sanctum token.
*/
Route::prefix('admin')->group(function () {
    Route::post('login', [Admin\AuthController::class, 'login'])->middleware('throttle:admin-login');
    Route::post('forgot-password', [Admin\PasswordResetController::class, 'forgot'])->middleware('throttle:admin-password');
    Route::post('reset-password', [Admin\PasswordResetController::class, 'reset'])->middleware('throttle:admin-password');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('me', [Admin\AuthController::class, 'me']);
        // Ten tries a minute per user: a session left open cannot be used to guess the current password.
        Route::patch('me', [Admin\AuthController::class, 'update'])->middleware('throttle:10,1');
        // Two-step verification of the signed-in user: the same limit, for the current password and the code.
        Route::prefix('me/two-factor')->middleware('throttle:10,1')->controller(Admin\TwoFactorController::class)->group(function () {
            Route::post('/', 'store');
            Route::post('confirm', 'confirm');
            Route::post('recovery-codes', 'recoveryCodes');
            Route::delete('/', 'destroy');
        });
        Route::get('blocks', [Admin\BlockController::class, 'index']);
        Route::post('logout', [Admin\AuthController::class, 'logout']);

        Route::apiResource('users', Admin\UserController::class)->except('show');
        Route::delete('users/{user}/two-factor', [Admin\TwoFactorController::class, 'disableFor']);
        // One site per install: it is created by the seeder or by cms:admin, never through the API.
        Route::apiResource('sites', Admin\SiteController::class)->only(['index', 'show', 'update']);

        Route::prefix('sites/{site}')->scopeBindings()->group(function () {
            Route::get('members', [Admin\SiteMemberController::class, 'index']);
            Route::post('members', [Admin\SiteMemberController::class, 'store']);
            Route::patch('members/{user}', [Admin\SiteMemberController::class, 'update']);
            Route::delete('members/{user}', [Admin\SiteMemberController::class, 'destroy']);

            Route::get('api-keys', [Admin\ApiKeyController::class, 'index']);
            Route::post('api-keys', [Admin\ApiKeyController::class, 'store']);
            Route::delete('api-keys/{apiKey}', [Admin\ApiKeyController::class, 'destroy']);

            Route::apiResource('collections', Admin\CollectionController::class);
            Route::apiResource('collections.entries', Admin\EntryController::class);
            Route::get('collections/{collection}/entries/{entry}/revisions', [Admin\EntryController::class, 'revisions']);
            Route::post('collections/{collection}/entries/{entry}/revisions/{revision}/restore', [Admin\EntryController::class, 'restore']);

            Route::get('webhooks', [Admin\WebhookController::class, 'index']);
            Route::post('webhooks', [Admin\WebhookController::class, 'store']);
            Route::patch('webhooks/{webhook}', [Admin\WebhookController::class, 'update']);
            Route::delete('webhooks/{webhook}', [Admin\WebhookController::class, 'destroy']);
            Route::post('webhooks/{webhook}/rotate-secret', [Admin\WebhookController::class, 'rotateSecret']);
            Route::post('webhooks/{webhook}/test', [Admin\WebhookController::class, 'test']);
            Route::get('webhooks/{webhook}/deliveries', [Admin\WebhookController::class, 'deliveries']);

            Route::post('pages/reorder', [Admin\PageController::class, 'reorder']);
            Route::apiResource('pages', Admin\PageController::class);
            Route::post('pages/{page}/duplicate', [Admin\PageController::class, 'duplicate']);
            Route::post('pages/{page}/home', [Admin\PageController::class, 'makeHome']);
            Route::delete('pages/{page}/draft', [Admin\PageController::class, 'discardDraft']);
            Route::get('pages/{page}/revisions', [Admin\PageController::class, 'revisions']);
            Route::post('pages/{page}/revisions/{revision}/restore', [Admin\PageController::class, 'restore']);
            Route::apiResource('menus', Admin\MenuController::class);
            Route::get('activity', [Admin\ActivityController::class, 'index']);
            Route::get('submissions', [Admin\FormSubmissionController::class, 'index']);
            Route::patch('submissions/{submission}', [Admin\FormSubmissionController::class, 'update']);
            Route::delete('submissions/{submission}', [Admin\FormSubmissionController::class, 'destroy']);
            Route::get('settings', [Admin\SiteSettingsController::class, 'show']);
            Route::patch('settings', [Admin\SiteSettingsController::class, 'update']);
            Route::post('appearance/preview', Admin\AppearancePreviewController::class);

            Route::post('preview/render', [PreviewController::class, 'render']);

            Route::get('media', [Admin\MediaController::class, 'index']);
            Route::post('media', [Admin\MediaController::class, 'store']);
            Route::patch('media/{media}', [Admin\MediaController::class, 'update']);
            Route::get('media/{media}/usage', [Admin\MediaController::class, 'usage']);
            Route::delete('media/{media}', [Admin\MediaController::class, 'destroy']);

            Route::get('trash', [Admin\TrashController::class, 'index']);
            Route::post('trash/{type}/{id}/restore', [Admin\TrashController::class, 'restore'])
                ->whereIn('type', Admin\TrashController::TYPES)->whereUuid('id');
            Route::delete('trash/{type}/{id}', [Admin\TrashController::class, 'destroy'])
                ->whereIn('type', Admin\TrashController::TYPES)->whereUuid('id');
        });
    });
});
