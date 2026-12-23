<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;

/**
 * Where a domain leads, and the address this server has on the internet.
 */
class PublicDns
{
    /**
     * Cloudflare's page that says which address a visitor comes from. By IP address, so it also
     * works where the DNS of the school network does not.
     */
    protected const PUBLIC_ADDRESS_URL = 'https://1.1.1.1/cdn-cgi/trace';

    /**
     * @return list<string>
     */
    public function addresses(string $domain): array
    {
        $records = @dns_get_record($domain.'.', DNS_A | DNS_AAAA) ?: [];

        return array_values(array_unique(array_filter(array_map(
            fn (array $record): ?string => $record['ip'] ?? $record['ipv6'] ?? null,
            $records,
        ))));
    }

    public function publicAddress(): ?string
    {
        $body = rescue(fn (): string => Http::connectTimeout(4)->timeout(6)->get(self::PUBLIC_ADDRESS_URL)->body(), '', report: false);

        return preg_match('/^ip=(\S+)$/m', $body, $matches) && filter_var($matches[1], FILTER_VALIDATE_IP) !== false ? $matches[1] : null;
    }
}
