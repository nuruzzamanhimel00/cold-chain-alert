<?php

namespace App\Services;

use App\Exceptions\UnsafeWebhookUrl;
use Illuminate\Support\Str;

/**
 * Protects against server side request forgery: webhook URLs must not reach
 * localhost, private networks or other special addresses.
 *
 * The URL is checked when it is saved and again before every request, because a
 * host name can later resolve to a different address.
 */
class WebhookUrlGuard
{
    /**
     * IPv6 ranges that wrap an IPv4 address and so could reach a private one:
     * NAT64 (64:ff9b::/96) and 6to4 (2002::/16). Also multicast (ff00::/8).
     */
    private const BLOCKED_IPV6_PREFIXES = ['0064ff9b', '2002', 'ff'];

    public function __construct(private DnsResolver $dns) {}

    /**
     * Check the URL and return the cURL "resolve" entries that pin the request
     * to the addresses that were checked.
     *
     * @return list<string>
     *
     * @throws UnsafeWebhookUrl
     */
    public function check(string $url): array
    {
        // Characters that URL parsers read differently from each other.
        if (preg_match('/[\s\\\\\x00-\x1f\x7f]/', $url)) {
            throw new UnsafeWebhookUrl('The URL contains characters that are not allowed.');
        }

        $parts = parse_url($url) ?: [];
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new UnsafeWebhookUrl('The URL must be a full http or https address.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new UnsafeWebhookUrl('The URL must not contain a user name or password.');
        }

        if ($this->privateUrlsAllowed()) {
            return [];
        }

        $addresses = $this->checkHost($host);

        // A literal address needs no DNS lookup and cannot change later.
        if (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP)) {
            return [];
        }

        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        $pinned = array_map(fn (string $ip) => str_contains($ip, ':') ? "[{$ip}]" : $ip, $addresses);

        return ["{$host}:{$port}:".implode(',', $pinned)];
    }

    /**
     * Check that a host name or IP address leads only to public addresses, and
     * return them. Callers connect to one of these, not to the name.
     *
     * @return non-empty-list<string>
     *
     * @throws UnsafeWebhookUrl
     */
    public function checkHost(string $host): array
    {
        $host = strtolower($host);
        $address = trim($host, '[]');

        if (filter_var($address, FILTER_VALIDATE_IP)) {
            $this->ensurePublic($address);

            return [$address];
        }

        // Rejects non-ASCII names, a trailing dot (which could miss the pinned
        // address) and other ways of writing an IP address, such as 2130706433
        // or 0x7f.1: a name never ends in a number.
        if (! preg_match('/^[a-z0-9_.-]*[a-z0-9_-]$/D', $host) || preg_match('/(^|\.)(0x[0-9a-f]*|\d+)$/D', $host)) {
            throw new UnsafeWebhookUrl('The URL host is not a valid domain name or IP address.');
        }

        $addresses = $this->dns->addresses($host);

        if ($addresses === []) {
            throw new UnsafeWebhookUrl('The URL host could not be resolved.');
        }

        // One private address among several is enough to refuse the host.
        foreach ($addresses as $resolved) {
            $this->ensurePublic($resolved);
        }

        return $addresses;
    }

    private function privateUrlsAllowed(): bool
    {
        return config()->boolean('coldchain.webhooks.allow_private_urls') && app()->environment('local');
    }

    private function ensurePublic(string $address): void
    {
        $isPublic = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false
            && ! $this->isSpecialAddress($address);

        if (! $isPublic) {
            throw new UnsafeWebhookUrl('The URL must not point to a local or private address.');
        }
    }

    /**
     * Ranges the global range filter lets through.
     */
    private function isSpecialAddress(string $address): bool
    {
        $binary = (string) inet_pton($address);

        // IPv4 multicast and reserved addresses start at 224.
        if (strlen($binary) === 4) {
            return ord($binary[0]) >= 224;
        }

        return Str::startsWith(bin2hex($binary), self::BLOCKED_IPV6_PREFIXES);
    }
}
