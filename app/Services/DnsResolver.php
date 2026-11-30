<?php

namespace App\Services;

class DnsResolver
{
    /**
     * Every IPv4 and IPv6 address of a host name, or none when it does not resolve.
     *
     * @return list<string>
     */
    public function addresses(string $host): array
    {
        // The system resolver, which also reads the hosts file.
        $ipv4 = gethostbynamel($host) ?: [];
        $ipv6 = array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6');

        return array_values(array_unique([...$ipv4, ...$ipv6]));
    }
}
