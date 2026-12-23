<?php

namespace App\Services;

use App\Support\PublicDns;
use App\Support\ServerProof;
use App\Support\ServerSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Whether the public address really works, tried out step by step: the domain exists, it leads
 * here, and it opens over HTTPS with a valid certificate. Each step with what to do when it does not.
 *
 * @phpstan-type Check array{key: string, label: string, value: string, tone: 'good'|'warn'|'bad', hint: string|null}
 */
class ServerAddressCheck
{
    /** The first visit to a new domain waits for its certificate to be made. */
    protected const SECONDS = 25;

    public function __construct(
        protected ServerSettings $settings,
        protected PublicDns $dns,
        protected CloudflareTunnel $tunnel,
    ) {}

    /**
     * @return list<array{key: string, label: string, value: string, tone: 'good'|'warn'|'bad', hint: string|null}>
     */
    public function run(): array
    {
        $domain = $this->settings->publicDomain();

        if ($domain === null) {
            return [];
        }

        $isTunnel = $this->settings->publicMode() === ServerSettings::PUBLIC_CLOUDFLARE;
        $addresses = $this->dns->addresses($domain);

        return array_values(array_filter([
            $isTunnel ? $this->tunnelCheck() : null,
            $isTunnel ? $this->tunnelDomain($domain, $addresses) : $this->directDomain($domain, $addresses),
            $addresses === [] ? null : $this->page($domain, $isTunnel),
        ]));
    }

    /**
     * @return array{key: string, label: string, value: string, tone: 'good'|'warn'|'bad', hint: string|null}
     */
    protected function tunnelCheck(): array
    {
        $status = $this->tunnel->status();

        return match ($status['state']) {
            CloudflareTunnel::CONNECTED => $this->check('tunnel', 'Cloudflare Tunnel', 'Tersambung', 'good'),
            CloudflareTunnel::STANDBY, CloudflareTunnel::CONNECTING => $this->check('tunnel', 'Cloudflare Tunnel', 'Sedang menyambung', 'warn', 'Tunggu sebentar, diperiksa lagi otomatis. Tetap begini setelah satu menit? Periksa tokennya dan pastikan komputer server tersambung ke internet.'),
            CloudflareTunnel::MISSING_PROGRAM => $this->check('tunnel', 'Cloudflare Tunnel', 'cloudflared belum terpasang', 'bad', 'Pasang cloudflared di komputer server (Mac: brew install cloudflared), lalu jalankan php artisan tunnel:run.'),
            default => $this->check('tunnel', 'Cloudflare Tunnel', 'Belum menyala', 'bad', config('server.is_package')
                ? 'Jalankan lagi ./install.sh di komputer server.'
                : 'Jalankan php artisan tunnel:run di komputer server dan biarkan tetap menyala.'),
        };
    }

    /**
     * @param  list<string>  $addresses
     * @return array{key: string, label: string, value: string, tone: 'good'|'warn'|'bad', hint: string|null}
     */
    protected function tunnelDomain(string $domain, array $addresses): array
    {
        return $addresses === []
            ? $this->check('domain', 'Domain', 'Belum ditemukan', 'bad', "Di Cloudflare, buka tunnel ini › Public Hostname, lalu tambahkan {$domain} dengan Service HTTP ".$this->tunnelService().'.')
            : $this->check('domain', 'Domain', 'Terdaftar di Cloudflare', 'good');
    }

    /**
     * @param  list<string>  $addresses
     * @return array{key: string, label: string, value: string, tone: 'good'|'warn'|'bad', hint: string|null}
     */
    protected function directDomain(string $domain, array $addresses): array
    {
        $publicAddress = $this->dns->publicAddress();

        if ($addresses === []) {
            return $this->check('domain', 'Domain', 'Belum ditemukan', 'bad', "Di tempat Anda membeli domain, buat catatan DNS: jenis A, nama {$domain}, isi ".($publicAddress ?? 'IP publik server ini').'. Perubahan DNS bisa butuh waktu sampai beberapa jam.');
        }

        if ($publicAddress === null) {
            return $this->check('domain', 'Domain', 'Mengarah ke '.implode(', ', $addresses), 'warn', 'IP publik server ini tidak dapat diketahui, jadi belum bisa dibandingkan. Pastikan komputer server tersambung ke internet.');
        }

        return in_array($publicAddress, $addresses, true)
            ? $this->check('domain', 'Domain', "Mengarah ke server ini ({$publicAddress})", 'good')
            : $this->check('domain', 'Domain', 'Mengarah ke '.implode(', ', $addresses), 'warn', "IP publik server ini {$publicAddress}. Ubah catatan A domain ke IP itu. Bila domain memang lewat proxy (misalnya awan oranye Cloudflare), abaikan peringatan ini.");
    }

    /**
     * Opens the public address as a visitor would and checks that this server answers.
     *
     * @return array{key: string, label: string, value: string, tone: 'good'|'warn'|'bad', hint: string|null}
     */
    protected function page(string $domain, bool $isTunnel): array
    {
        try {
            return $this->opensHere($domain)
                ? $this->check('page', 'Buka lewat HTTPS', 'Berhasil, sertifikat sah', 'good')
                : $this->otherServer($domain, $isTunnel);
        } catch (ConnectionException $exception) {
            if ($isTunnel) {
                return $this->check('page', 'Buka lewat HTTPS', 'Tidak terbuka', 'bad', 'Pastikan komputer server tersambung ke internet, lalu periksa lagi.');
            }

            if ($this->isCertificateProblem($exception)) {
                return $this->certificateProblem();
            }
        }

        // Many routers cannot open their own public address from inside. A valid certificate is only
        // given out after the internet reached this server, so finding one here proves the same.
        try {
            if ($this->opensHere($domain, throughThisComputer: true)) {
                return $this->check('page', 'Buka lewat HTTPS', 'Berhasil, sertifikat sah', 'good', 'Dari dalam jaringan sekolah domain ini mungkin tidak terbuka, karena router tidak dapat membuka alamat publiknya sendiri. Di sekolah, pakai alamat lokal.');
            }
        } catch (ConnectionException $exception) {
            if ($this->isCertificateProblem($exception)) {
                return $this->certificateProblem();
            }
        }

        return $this->check('page', 'Buka lewat HTTPS', 'Tidak terjangkau dari internet', 'bad', 'Di router, teruskan port 80 dan 443 (port forwarding) ke IP lokal server ini. Internet sekolah tanpa IP publik? Pakai Cloudflare Tunnel.');
    }

    protected function opensHere(string $domain, bool $throughThisComputer = false): bool
    {
        $question = Str::random(ServerProof::QUESTION_LENGTH);

        $response = Http::connectTimeout(8)
            ->timeout(self::SECONDS)
            ->withoutRedirecting()
            ->withOptions($throughThisComputer ? ['curl' => [CURLOPT_RESOLVE => ["{$domain}:443:127.0.0.1"]]] : [])
            ->get("https://{$domain}".route('server-address.proof', ['question' => $question], false));

        return $response->successful() && hash_equals(ServerProof::sign($question), trim($response->body()));
    }

    /**
     * @return array{key: string, label: string, value: string, tone: 'good'|'warn'|'bad', hint: string|null}
     */
    protected function otherServer(string $domain, bool $isTunnel): array
    {
        return $this->check('page', 'Buka lewat HTTPS', 'Bukan server ini yang menjawab', 'bad', $isTunnel
            ? "Di Cloudflare, buka tunnel ini › Public Hostname › {$domain}. Isi Service: HTTP ".$this->tunnelService().'.'
            : 'Domain ini membuka server atau situs lain. Periksa catatan DNS dan port forwarding di router.');
    }

    /**
     * @return array{key: string, label: string, value: string, tone: 'good'|'warn'|'bad', hint: string|null}
     */
    protected function certificateProblem(): array
    {
        return $this->check('page', 'Buka lewat HTTPS', 'Sertifikat belum jadi', 'bad', config('server.is_package')
            ? 'Sertifikat dibuat otomatis setelah domain mengarah ke sini dan port 80 serta 443 terbuka. Benahi langkah di atas, tunggu satu menit, lalu periksa lagi.'
            : 'Pasang Caddy untuk domain ini (php artisan lan:caddy): sertifikatnya dibuat otomatis.');
    }

    protected function isCertificateProblem(ConnectionException $exception): bool
    {
        return preg_match('/cURL error (35|51|58|59|60|77|83)\b/', $exception->getMessage()) === 1;
    }

    protected function tunnelService(): string
    {
        return (string) preg_replace('#^https?://#', '', (string) config('server.tunnel_target'));
    }

    /**
     * @param  'good'|'warn'|'bad'  $tone
     * @return array{key: string, label: string, value: string, tone: 'good'|'warn'|'bad', hint: string|null}
     */
    protected function check(string $key, string $label, string $value, string $tone, ?string $hint = null): array
    {
        return ['key' => $key, 'label' => $label, 'value' => $value, 'tone' => $tone, 'hint' => $hint];
    }
}
