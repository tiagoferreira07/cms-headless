<?php

namespace App\Support;

/**
 * The full address of a public page, always from APP_URL and never from the request's Host header,
 * so a request with a forged host cannot put another domain in the sitemap or in a canonical link.
 */
final class PublicUrl
{
    public static function to(string $path): string
    {
        $path = '/'.ltrim($path, '/');

        // Like url(): the home page has no trailing slash.
        return rtrim((string) config('app.url'), '/').($path === '/' ? '' : $path);
    }
}
