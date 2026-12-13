<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Finds the site from the API key sent as "Authorization: Bearer <key>" or "X-Api-Key: <key>".
 * Keys in the query string are refused on purpose: URLs end up in logs.
 * Every route of the public API reads content, so the key needs the "read" ability.
 */
class AuthenticateApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $plain = $request->bearerToken() ?: $request->header('X-Api-Key');
        $key = is_string($plain) && str_starts_with($plain, 'cms_') ? ApiKey::findActive($plain) : null;

        if (! $key) {
            return response()->json(['message' => 'É precisa uma chave de API válida.'], 401);
        }

        if (! $key->allows('read')) {
            return response()->json(['message' => 'Esta chave de API não tem a permissão "read" (leitura), necessária para usar a API.'], 403);
        }

        if (! $key->last_used_at || $key->last_used_at->lt(now()->subMinute())) {
            ApiKey::whereKey($key->id)->update(['last_used_at' => now()]);
        }

        $request->attributes->set('api_key', $key);
        $request->attributes->set('site', $key->site);

        return $next($request);
    }
}
