<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Models\ApiKey;
use App\Models\Site;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Shared by the public API controllers: the site from the API key, preview mode, and cache headers. */
trait PublicApiResponses
{
    private function site(Request $request): Site
    {
        return $request->attributes->get('site');
    }

    /** Drafts are shown only with ?preview=1 and a key that has the "preview" ability. */
    private function isPreview(Request $request): bool
    {
        /** @var ApiKey $key */
        $key = $request->attributes->get('api_key');

        return $request->boolean('preview') && $key->allows('preview');
    }

    /**
     * "private": browsers may keep the answer, but a shared cache (CDN, proxy) may not give it
     * to someone else, because each answer was asked for with an API key.
     */
    private function respond(Request $request, array $payload): JsonResponse
    {
        $seconds = config('cms.api.cache_seconds');

        return response()->json($payload)->header(
            'Cache-Control',
            $this->isPreview($request) || $seconds <= 0 ? 'no-store' : "private, max-age=$seconds",
        );
    }
}
