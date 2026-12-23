<?php

namespace App\Services;

use App\Support\ServerSettings;
use Illuminate\Http\Request;

/**
 * The addresses this server is opened on: the IP addresses and name on the school network, and the
 * domain on the internet (page Alamat Server).
 */
class ServerAddress
{
    public function __construct(
        protected ServerSettings $settings,
        protected OnlineAddress $onlineAddress,
    ) {}

    /**
     * The address on the internet, always over HTTPS, or null when that is off.
     */
    public function publicUrl(): ?string
    {
        $domain = $this->settings->publicDomain();

        return $domain !== null ? "https://{$domain}" : null;
    }

    /**
     * The IPv4 addresses of this computer on the school network, without loopback.
     *
     * @return list<string>
     */
    public function lanAddresses(): array
    {
        $configured = array_filter(array_map('trim', explode(',', (string) config('server.lan_addresses'))));
        $addresses = $configured !== [] ? $configured : $this->interfaceAddresses();

        return array_values(array_unique(array_filter(
            $addresses,
            fn (string $address): bool => filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false && ! str_starts_with($address, '127.'),
        )));
    }

    /**
     * The addresses students type on the school network, on the port this server is opened on.
     *
     * @return list<string>
     */
    public function lanUrls(Request $request): array
    {
        return array_map(fn (string $address): string => 'http://'.$address.$this->portSuffix($this->lanPort($request)), $this->lanAddresses());
    }

    /**
     * The port students open: as configured, else the one this page was opened on (when it was
     * opened on the school network), else 2026 of lan:serve.
     */
    public function lanPort(Request $request): int
    {
        $configured = config('server.lan_port') ?: config('app.lan_public_port');

        if (is_numeric($configured)) {
            return (int) $configured;
        }

        return $request->isSecure() || $request->getHost() === $this->settings->publicDomain()
            ? (int) (parse_url((string) config('app.url'), PHP_URL_PORT) ?: 80)
            : (int) $request->getPort();
    }

    /**
     * Whether a host is an address of this server. The Host header is written by the visitor, so
     * nothing sent to someone else (the link of a reset email) may be built from another one.
     */
    public function isOwnHost(string $host): bool
    {
        $host = strtolower(trim($host, '[]'));

        $known = array_filter([
            'localhost',
            '127.0.0.1',
            '::1',
            parse_url((string) config('app.url'), PHP_URL_HOST) ?: null,
            trim((string) config('app.lan_host')),
            $this->settings->publicDomain(),
            ...$this->lanAddresses(),
        ]);

        if (in_array($host, array_map('strtolower', $known), true)) {
            return true;
        }

        $onlineUrl = $this->onlineAddress->url();

        return $onlineUrl !== null && parse_url($onlineUrl, PHP_URL_HOST) === $host;
    }

    /**
     * The start of a link that leaves this page (an email): the address the visitor uses when it is
     * one of this server's, else the public domain, else APP_URL.
     */
    public function rootForLinks(?Request $request): string
    {
        if ($request !== null && $request->getHost() !== '' && $this->isOwnHost($request->getHost())) {
            return $request->getSchemeAndHttpHost();
        }

        return $this->publicUrl() ?? rtrim((string) config('app.url'), '/');
    }

    protected function portSuffix(int $port): string
    {
        return $port === 80 ? '' : ":{$port}";
    }

    /**
     * @return list<string>
     */
    protected function interfaceAddresses(): array
    {
        $addresses = [];

        foreach (function_exists('net_get_interfaces') ? (@net_get_interfaces() ?: []) : [] as $name => $interface) {
            // Virtual networks of Docker and virtual machines: no student can open those.
            if (($interface['up'] ?? true) === false || preg_match('/^(lo|docker|br-|veth|virbr|vmnet|vboxnet|bridge|utun|tun|tap)/', (string) $name)) {
                continue;
            }

            foreach ($interface['unicast'] ?? [] as $unicast) {
                if (is_string($unicast['address'] ?? null)) {
                    $addresses[] = $unicast['address'];
                }
            }
        }

        return $addresses;
    }
}
