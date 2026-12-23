<?php

namespace App\Services;

use App\Support\ServerSettings;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

/**
 * The Cloudflare Tunnel of the public domain, kept running by "php artisan tunnel:run". Its state
 * is a small file beside the settings, so the page can ask for it from another process.
 */
class CloudflareTunnel
{
    public const OFF = 'off';

    /** tunnel:run is there, and starts the tunnel as soon as it reads that one is wanted. */
    public const STANDBY = 'standby';

    public const CONNECTING = 'connecting';

    public const CONNECTED = 'connected';

    public const MISSING_PROGRAM = 'missing-program';

    /** A state older than this was left behind by a tunnel:run that is no longer there. */
    protected const FRESH_SECONDS = 30;

    public function __construct(protected ServerSettings $settings) {}

    /**
     * The token of the tunnel that has to run now, or null when none has to.
     */
    public function wantedToken(): ?string
    {
        return $this->settings->refresh()->publicMode() === ServerSettings::PUBLIC_CLOUDFLARE ? $this->settings->tunnelToken() : null;
    }

    /**
     * @return array{state: string}
     */
    public function status(): array
    {
        $contents = @file_get_contents($this->path());
        $status = is_string($contents) ? json_decode($contents, true) : null;
        $isFresh = is_array($status) && is_int($status['at'] ?? null) && abs(now()->timestamp - $status['at']) <= self::FRESH_SECONDS;

        return ['state' => $isFresh && is_string($status['state'] ?? null) ? $status['state'] : self::OFF];
    }

    public function record(string $state): void
    {
        File::ensureDirectoryExists(dirname($this->path()));
        File::replace($this->path(), (string) json_encode(['state' => $state, 'at' => now()->timestamp]));
    }

    public function forget(): void
    {
        File::delete($this->path());
    }

    /**
     * Whether cloudflared has a connection to Cloudflare, as it says itself.
     */
    public function isConnected(): bool
    {
        return (bool) rescue(fn (): bool => Http::timeout(2)->get('http://'.config('server.tunnel_metrics').'/ready')->successful(), false, report: false);
    }

    protected function path(): string
    {
        return dirname((string) config('server.settings_path')).'/tunnel.json';
    }
}
