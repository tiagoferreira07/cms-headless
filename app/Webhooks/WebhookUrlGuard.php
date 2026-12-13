<?php

namespace App\Webhooks;

use Closure;

/**
 * Stops webhooks from being used to reach the server's own network (SSRF):
 * by default a webhook may only call public addresses over HTTPS.
 * Local development can allow private addresses with CMS_WEBHOOKS_ALLOW_PRIVATE=true.
 *
 * check() also returns the IPs it verified, so SendWebhook can connect to exactly those:
 * otherwise the DNS could answer a public IP to the check and a private one to the request (DNS rebinding).
 */
final class WebhookUrlGuard
{
    /** @var (Closure(string): list<string>)|null */
    private static ?Closure $resolver = null;

    /** Returns why the URL is refused, or null when it may be called. */
    public static function problem(string $url): ?string
    {
        return self::check($url)['problem'];
    }

    /**
     * Checks the URL. "ips" are the verified addresses of its host (empty when private addresses
     * are allowed, because then nothing is resolved). "temporary" is true when the host has no
     * address right now, which can be a passing DNS failure.
     *
     * @return array{problem: ?string, ips: list<string>, temporary: bool}
     */
    public static function check(string $url): array
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = $parts['host'] ?? null;
        $allowPrivate = (bool) config('cms.webhooks.allow_private');

        if (! $host || ! in_array($scheme, ['http', 'https'], true)) {
            return self::refuse('O endereço tem de começar por https://.');
        }
        if ($scheme !== 'https' && ! $allowPrivate) {
            return self::refuse('Os webhooks têm de usar https://.');
        }
        if ($allowPrivate) {
            return ['problem' => null, 'ips' => [], 'temporary' => false];
        }

        $host = trim($host, '[]');
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::resolve($host);

        if ($ips === []) {
            return self::refuse('Não foi possível encontrar o endereço IP deste domínio.', temporary: true);
        }

        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return self::refuse('Os webhooks não podem chamar endereços privados ou locais.');
            }
        }

        return ['problem' => null, 'ips' => $ips, 'temporary' => false];
    }

    /**
     * Replaces the DNS lookup, for tests. Null restores the real one.
     *
     * @param  (Closure(string): list<string>)|null  $resolver
     */
    public static function resolveUsing(?Closure $resolver): void
    {
        self::$resolver = $resolver;
    }

    /** @return array{problem: string, ips: list<string>, temporary: bool} */
    private static function refuse(string $problem, bool $temporary = false): array
    {
        return ['problem' => $problem, 'ips' => [], 'temporary' => $temporary];
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        if (strtolower($host) === 'localhost' || str_ends_with(strtolower($host), '.localhost')) {
            return ['127.0.0.1'];
        }

        if (self::$resolver) {
            return array_values((self::$resolver)($host));
        }

        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        return array_values(array_filter(array_map(fn ($r) => $r['ip'] ?? $r['ipv6'] ?? null, $records)));
    }
}
