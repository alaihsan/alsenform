<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * What the installer and the page Alamat Server save about this server: when it was installed and
 * how it is opened from the internet. Kept in a file (config/server.php) that is read once per
 * request, so it works before there is a database and while the database is down.
 */
class ServerSettings
{
    /** Only on the school network. */
    public const PUBLIC_OFF = 'off';

    /** The domain leads straight to this server: ports 80 and 443 reach it, HTTPS is made here. */
    public const PUBLIC_DIRECT = 'direct';

    /** The domain leads here through a Cloudflare Tunnel: no public IP or open port is needed. */
    public const PUBLIC_CLOUDFLARE = 'cloudflare';

    public const PUBLIC_MODES = [self::PUBLIC_OFF, self::PUBLIC_DIRECT, self::PUBLIC_CLOUDFLARE];

    /**
     * @var array<string, mixed>|null
     */
    protected ?array $values = null;

    public function publicMode(): string
    {
        $mode = $this->values()['public_mode'] ?? self::PUBLIC_OFF;

        return in_array($mode, self::PUBLIC_MODES, true) && $this->savedDomain() !== null ? $mode : self::PUBLIC_OFF;
    }

    /**
     * The domain the server is opened on from the internet, or null when that is off.
     */
    public function publicDomain(): ?string
    {
        return $this->publicMode() === self::PUBLIC_OFF ? null : $this->savedDomain();
    }

    /**
     * The domain last filled in, also while the public address is off.
     */
    public function savedDomain(): ?string
    {
        $domain = $this->values()['public_domain'] ?? null;

        return is_string($domain) && $domain !== '' ? $domain : null;
    }

    public function tunnelToken(): ?string
    {
        $encrypted = $this->values()['tunnel_token'] ?? null;

        if (! is_string($encrypted) || $encrypted === '') {
            return null;
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (DecryptException) {
            // Saved with another APP_KEY: it has to be filled in again.
            return null;
        }
    }

    /**
     * Saves how the server is opened from the internet. A token left out (null) keeps the saved one.
     */
    public function savePublicAddress(string $mode, ?string $domain, ?string $tunnelToken = null): void
    {
        $this->save([
            'public_mode' => $mode,
            'public_domain' => $domain ?? $this->savedDomain(),
            ...($tunnelToken !== null ? ['tunnel_token' => Crypt::encryptString($tunnelToken)] : []),
        ]);
    }

    public function installedAt(): ?Carbon
    {
        $installedAt = $this->values()['installed_at'] ?? null;

        return is_string($installedAt) ? Carbon::parse($installedAt) : null;
    }

    public function markInstalled(): void
    {
        $this->save(['installed_at' => now()->toIso8601String()]);
    }

    /**
     * Forgets what was read, so the next question reads the file again (tunnel:run keeps running).
     */
    public function refresh(): static
    {
        $this->values = null;

        return $this;
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    protected function save(array $changes): void
    {
        $path = $this->path();
        $this->refresh();
        $values = [...$this->values(), ...$changes];

        File::ensureDirectoryExists(dirname($path));

        // Written beside it and moved over it: a request never reads half a file.
        $temporary = $path.'.'.bin2hex(random_bytes(6)).'.tmp';
        $isWritten = @file_put_contents($temporary, json_encode($values, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) !== false;

        if (! $isWritten || ! @chmod($temporary, 0600) || ! @rename($temporary, $path)) {
            @unlink($temporary);

            throw new RuntimeException("Pengaturan server tidak dapat disimpan di {$path}. Periksa izin tulis folder storage.");
        }

        $this->values = $values;
    }

    /**
     * @return array<string, mixed>
     */
    protected function values(): array
    {
        if ($this->values === null) {
            $contents = @file_get_contents($this->path());
            $values = is_string($contents) ? json_decode($contents, true) : null;
            $this->values = is_array($values) ? $values : [];
        }

        return $this->values;
    }

    protected function path(): string
    {
        return (string) config('server.settings_path');
    }
}
