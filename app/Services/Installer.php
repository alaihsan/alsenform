<?php

namespace App\Services;

use App\Models\User;
use App\Support\EnvironmentFile;
use App\Support\ServerSettings;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * The first start of a server (/pasang and php artisan app:install): finds out what is still
 * missing, connects the database, and makes the school's own admin account.
 *
 * The installer is only open on a server without any account, and only to who holds the setup code:
 * a file on the server itself. Someone who finds the server first cannot make themselves admin.
 */
class Installer
{
    /** Letters and digits that cannot be mistaken for one another when typed over. */
    protected const CODE_CHARACTERS = 'abcdefghjkmnpqrstuvwxyz23456789';

    protected const CODE_LENGTH = 12;

    protected const EXTENSIONS = [
        'mbstring' => 'membaca teks soal',
        'openssl' => 'mengamankan sesi masuk',
        'gd' => 'mengecilkan gambar soal',
        'zip' => 'mengimpor Word, Moodle, dan ExamView',
        'dom' => 'membaca berkas Word dan Moodle',
        'fileinfo' => 'memeriksa jenis berkas unggahan',
    ];

    public function __construct(
        protected ServerSettings $settings,
        protected EnvironmentFile $environment,
    ) {}

    /**
     * Whether this server still has to be installed. A server that already has accounts is marked
     * as installed the first time this is asked, so it costs nothing from then on.
     */
    public function isOpen(): bool
    {
        if (! config('server.installer') || $this->settings->installedAt() !== null) {
            return false;
        }

        try {
            if ($this->hasAccounts()) {
                rescue(fn () => $this->settings->markInstalled(), report: false);

                return false;
            }

            return true;
        } catch (Throwable) {
            // A database that is down is no new server: the error page says so, not the installer.
            // Without a key nothing was ever saved here, so there the database is yet to be set up.
            return ! $this->hasAppKey();
        }
    }

    /**
     * The code that opens the installer, made the first time it is asked for.
     */
    public function setupCode(): string
    {
        $path = $this->setupCodePath();
        $code = trim((string) @file_get_contents($path));

        if ($code !== '') {
            return $code;
        }

        $code = '';
        for ($position = 0; $position < self::CODE_LENGTH; $position++) {
            $code .= self::CODE_CHARACTERS[random_int(0, strlen(self::CODE_CHARACTERS) - 1)];
        }

        File::ensureDirectoryExists(dirname($path));

        if (@file_put_contents($path, $code."\n", LOCK_EX) === false) {
            throw new RuntimeException('Folder storage tidak dapat ditulis. Beri izin tulis pada folder storage dan bootstrap/cache, lalu coba lagi.');
        }

        @chmod($path, 0600);

        return $code;
    }

    public function isSetupCode(mixed $code): bool
    {
        return is_string($code) && hash_equals($this->setupCode(), strtolower(trim($code)));
    }

    public function setupCodePath(): string
    {
        return dirname((string) config('server.settings_path')).'/kode-pemasangan.txt';
    }

    /**
     * What this computer must have before anything else, with what to do about what is missing.
     *
     * @return list<array{label: string, passed: bool, hint: string}>
     */
    public function requirements(): array
    {
        $checks = [[
            'label' => 'PHP 8.2 atau lebih baru',
            'passed' => PHP_VERSION_ID >= 80200,
            'hint' => 'Versi sekarang: '.PHP_VERSION.'. Perbarui PHP di komputer ini.',
        ]];

        $checks[] = [
            'label' => 'Ekstensi PHP pdo_pgsql atau pdo_mysql',
            'passed' => extension_loaded('pdo_pgsql') || extension_loaded('pdo_mysql'),
            'hint' => 'Dipakai untuk menyimpan data di PostgreSQL atau MySQL. Aktifkan di php.ini, lalu jalankan ulang server.',
        ];

        foreach (self::EXTENSIONS as $extension => $purpose) {
            $checks[] = [
                'label' => "Ekstensi PHP {$extension}",
                'passed' => extension_loaded($extension),
                'hint' => "Dipakai untuk {$purpose}. Aktifkan di php.ini, lalu jalankan ulang server.",
            ];
        }

        foreach (['storage' => storage_path(), 'bootstrap/cache' => app()->bootstrapPath('cache')] as $label => $path) {
            $checks[] = [
                'label' => "Folder {$label} dapat ditulis",
                'passed' => is_writable($path),
                'hint' => "Beri izin tulis pada folder {$path} untuk pengguna yang menjalankan PHP.",
            ];
        }

        $checks[] = [
            'label' => 'Tampilan aplikasi sudah dibuat',
            'passed' => is_file(public_path('build/manifest.json')),
            'hint' => 'Jalankan di folder aplikasi: npm install && npm run build',
        ];

        return $checks;
    }

    /**
     * Whether the application can use the database it is set up with.
     */
    public function isDatabaseReady(): bool
    {
        try {
            DB::connection()->getPdo();

            // Not SQLite, which Laravel falls back to without settings: too slow for a whole class.
            return in_array(DB::connection()->getDriverName(), ['pgsql', 'mysql', 'mariadb'], true);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Tries the given PostgreSQL server, makes the database when it is not there yet, and keeps the
     * settings in .env only once it works.
     *
     * @param  array{host: string, port: int, database: string, username: string, password: string}  $database
     *
     * @throws RuntimeException with what is wrong, for the admin
     */
    public function connectDatabase(array $database): void
    {
        try {
            $this->openDatabase($database, $database['database']);
        } catch (PDOException $exception) {
            if (! $this->isMissingDatabase($exception)) {
                throw new RuntimeException($this->explainDatabaseError($exception, $database), previous: $exception);
            }

            $this->createDatabase($database);
        }

        $this->environment->set([
            'DB_CONNECTION' => 'pgsql',
            'DB_HOST' => $database['host'],
            'DB_PORT' => (string) $database['port'],
            'DB_DATABASE' => $database['database'],
            'DB_USERNAME' => $database['username'],
            'DB_PASSWORD' => $database['password'],
        ]);
        $this->ensureAppKey();
    }

    /**
     * Fills the database and makes the admin account. Runs once: whoever comes second finds the
     * installer closed.
     *
     * @param  array{school: string, name: string, email: string, password: string, public_mode?: string, public_domain?: string|null, tunnel_token?: string|null}  $details
     */
    public function install(array $details): User
    {
        @set_time_limit(300);

        return Cache::store('file')->lock('app-install', 300)->block(60, function () use ($details): User {
            $this->settings->refresh();

            if (! $this->isOpen()) {
                throw new RuntimeException('Server ini sudah terpasang. Silakan masuk.');
            }

            $this->ensureAppKey();
            Artisan::call('migrate', ['--force' => true]);

            $admin = new User;
            $admin->forceFill([
                'name' => $details['name'],
                'email' => $details['email'],
                'password' => Hash::make($details['password']),
                'role' => 'admin',
                'is_admin' => true,
                'must_change_password' => false,
                'email_verified_at' => now(),
                'school_origin' => $details['school'],
                'quiz_preferences' => ['default_school_name' => $details['school']],
            ])->save();

            $this->settings->savePublicAddress(
                $details['public_mode'] ?? ServerSettings::PUBLIC_OFF,
                $details['public_domain'] ?? null,
                $details['tunnel_token'] ?? null,
            );
            $this->settings->markInstalled();

            if (! file_exists(public_path('storage'))) {
                rescue(fn () => Artisan::call('storage:link'), report: false);
            }

            @unlink($this->setupCodePath());

            return $admin;
        });
    }

    protected function hasAppKey(): bool
    {
        return trim((string) config('app.key')) !== '';
    }

    /**
     * The key sessions and saved secrets are encrypted with, made on a server that has none.
     */
    protected function ensureAppKey(): void
    {
        if ($this->hasAppKey()) {
            return;
        }

        $key = 'base64:'.base64_encode(random_bytes(32));
        $this->environment->set(['APP_KEY' => $key]);
        config(['app.key' => $key]);
    }

    protected function hasAccounts(): bool
    {
        return Schema::hasTable('users') && DB::table('users')->exists();
    }

    /**
     * @param  array{host: string, port: int, username: string, password: string}  $database
     */
    protected function openDatabase(array $database, string $name): PDO
    {
        return new PDO(
            sprintf("pgsql:host='%s';port=%d;dbname='%s';connect_timeout=5", $this->escapeDsn($database['host']), $database['port'], $this->escapeDsn($name)),
            $database['username'],
            $database['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    }

    /**
     * @param  array{host: string, port: int, database: string, username: string, password: string}  $database
     */
    protected function createDatabase(array $database): void
    {
        try {
            $this->openDatabase($database, 'postgres')->exec('create database "'.str_replace('"', '""', $database['database']).'"');
        } catch (PDOException $exception) {
            throw new RuntimeException("Database \"{$database['database']}\" belum ada dan pengguna \"{$database['username']}\" tidak boleh membuatnya. Buat dulu database itu di PostgreSQL, lalu coba lagi.", previous: $exception);
        }
    }

    protected function isMissingDatabase(PDOException $exception): bool
    {
        return str_contains($exception->getMessage(), 'does not exist') && str_contains($exception->getMessage(), 'database "');
    }

    /**
     * @param  array{host: string, port: int, username: string}  $database
     */
    protected function explainDatabaseError(PDOException $exception, array $database): string
    {
        $message = $exception->getMessage();

        return match (true) {
            str_contains($message, 'password authentication failed'), str_contains($message, 'no password supplied') => "Kata sandi untuk pengguna \"{$database['username']}\" tidak cocok.",
            str_contains($message, 'role "') => "Pengguna \"{$database['username']}\" tidak ada di PostgreSQL.",
            str_contains($message, 'could not translate host name') => "Alamat server \"{$database['host']}\" tidak ditemukan.",
            str_contains($message, 'Connection refused'), str_contains($message, 'timeout expired') => "PostgreSQL tidak menjawab di {$database['host']} port {$database['port']}. Pastikan PostgreSQL menyala dan portnya benar.",
            str_contains($message, 'no pg_hba.conf entry') => 'PostgreSQL menolak komputer ini. Izinkan alamatnya di pg_hba.conf.',
            default => 'Database belum tersambung. Periksa lagi isian di bawah.',
        };
    }

    protected function escapeDsn(string $value): string
    {
        return addcslashes($value, "\\'");
    }
}
