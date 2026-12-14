<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers on every response (public site, API and admin panel).
 *
 * The admin panel also gets a strict Content-Security-Policy: scripts run only from this origin
 * or with the nonce of the page (Vite adds it to its tags; admin.blade.php to its inline script).
 * The policy is left out while the Vite dev server runs ("npm run dev"), because it serves from another port.
 * Frames are allowed from the same origin only: the page editor shows its preview in an iframe of this site.
 * The Aparência preview is an iframe srcdoc, which takes this policy too: the site's layout loads its CSS,
 * scripts and fonts from this origin (Vite) and works there; an inline <script> in it would not run.
 */
class SecurityHeaders
{
    /** @var array<string, string> */
    private const HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'X-Frame-Options' => 'SAMEORIGIN',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
    ];

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = $this->needsAdminPolicy($request) ? Vite::useCspNonce() : null;

        $response = $next($request);

        $headers = self::HEADERS;
        if ($request->isSecure()) {
            $headers['Strict-Transport-Security'] = config('cms.hsts_include_subdomains')
                ? 'max-age=31536000; includeSubDomains'
                : 'max-age=31536000';
        }
        if ($nonce !== null) {
            $headers['Content-Security-Policy'] = $this->adminPolicy($nonce);
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }

    private function needsAdminPolicy(Request $request): bool
    {
        return $request->is('admin', 'admin/*') && ! Vite::isRunningHot();
    }

    /**
     * The panel's policy. Inline styles stay allowed because Vue sets style attributes;
     * images may come from any https address (media on S3, links pasted by editors), and also from
     * APP_URL and the media disk, because media URLs are built from them: the panel opened at
     * http://127.0.0.1:8000 with APP_URL=http://localhost:8000 still shows its thumbnails.
     * Videos (media-src) come from the same places as the images: the file thumbnails and the
     * Aparência preview, whose iframe srcdoc document takes this policy.
     */
    private function adminPolicy(string $nonce): string
    {
        $assets = $this->originOf((string) config('app.asset_url'));
        $images = implode(' ', array_unique(array_filter([
            $this->originOf((string) config('app.url')),
            $this->originOf((string) config('filesystems.disks.'.config('cms.media.disk').'.url')),
        ])));

        return implode('; ', [
            "default-src 'self'",
            trim("script-src 'self' 'nonce-{$nonce}' {$assets}"),
            trim("style-src 'self' 'unsafe-inline' {$assets}"),
            trim("img-src 'self' data: blob: https: {$images}"),
            trim("media-src 'self' https: {$images}"),
            trim("font-src 'self' data: {$assets}"),
            "connect-src 'self'",
            "frame-src 'self'",
            "frame-ancestors 'self'",
            "base-uri 'self'",
            "form-action 'self'",
            "object-src 'none'",
        ]);
    }

    /** The scheme, host and port of an absolute URL, or "" for a relative or empty one. */
    private function originOf(string $url): string
    {
        $parts = parse_url($url);
        if (! isset($parts['scheme'], $parts['host'])) {
            return '';
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
