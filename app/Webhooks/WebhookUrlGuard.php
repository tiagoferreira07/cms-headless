<?php

namespace App\Webhooks;

/**
 * Stops webhooks from being used to reach the server's own network (SSRF):
 * by default a webhook may only call public addresses over HTTPS.
 * Local development can allow private addresses with CMS_WEBHOOKS_ALLOW_PRIVATE=true.
 */
final class WebhookUrlGuard
{
    /** Returns why the URL is refused, or null when it may be called. */
    public static function problem(string $url): ?string
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = $parts['host'] ?? null;
        $allowPrivate = (bool) config('cms.webhooks.allow_private');

        if (! $host || ! in_array($scheme, ['http', 'https'], true)) {
            return 'The URL must start with https://.';
        }
        if ($scheme !== 'https' && ! $allowPrivate) {
            return 'Webhooks must use https://.';
        }
        if ($allowPrivate) {
            return null;
        }

        $host = trim($host, '[]');
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::resolve($host);

        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return 'Webhooks cannot call private or local addresses.';
            }
        }

        return null;
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        if (strtolower($host) === 'localhost' || str_ends_with(strtolower($host), '.localhost')) {
            return ['127.0.0.1'];
        }

        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        return array_values(array_filter(array_map(fn ($r) => $r['ip'] ?? $r['ipv6'] ?? null, $records)));
    }
}
