<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\QuizSession;
use App\Models\ServerError;
use App\Models\User;
use App\Support\AssetBuild;
use App\Support\DisplayTime;
use App\Support\PendingMigrations;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * Kesehatan Server: what to look at on the server before (and during) an exam, each with whether
 * it is fine ("good"), worth a look ("warn") or needs fixing ("bad") and what to do.
 */
class ServerHealth
{
    /**
     * A page that has been in touch this recently counts as an exam being worked on now.
     */
    public const WORKING_WITHIN_SECONDS = 60;

    public function __construct(
        protected DatabaseBackup $backup,
        protected FileBackup $fileBackup,
        protected AssetBuild $assetBuild,
        protected PendingMigrations $pendingMigrations,
        protected OnlineAddress $onlineAddress,
        protected LocalCi $ci,
        protected LocalDeploy $deploy,
        protected LocalCiWatch $watch,
    ) {}

    /**
     * @return list<array{key: string, label: string, value: string, detail: string|null, tone: 'good'|'warn'|'bad', hint: string|null}>
     */
    public function checks(): array
    {
        return array_values(array_filter([
            $this->database(),
            $this->cache(),
            $this->online(),
            $this->exams(),
            $this->serverErrors(),
            $this->backup(),
            $this->fileBackup(),
            $this->disk(),
            $this->migrations(),
            $this->build(),
            // The package is updated as a whole by ./install.sh: there is no code to test in it.
            config('server.is_package') ? null : $this->cicd(),
            $this->environment(),
            $this->sampleAdmin(),
            $this->logs(),
        ]));
    }

    /**
     * The worst tone of the checks: what the page says at the top.
     *
     * @param  list<array{tone: string}>  $checks
     */
    public function overall(array $checks): string
    {
        $tones = array_column($checks, 'tone');

        return in_array('bad', $tones, true) ? 'bad' : (in_array('warn', $tones, true) ? 'warn' : 'good');
    }

    /**
     * @return array{key: string, label: string, value: string, detail: string|null, tone: 'good'|'warn'|'bad', hint: string|null}
     */
    protected function database(): array
    {
        try {
            $started = hrtime(true);
            DB::select('select 1');
            $milliseconds = (hrtime(true) - $started) / 1_000_000;
        } catch (Throwable) {
            return $this->check('database', 'Database', 'Tidak terhubung', null, 'bad', 'Nyalakan layanan database (PostgreSQL/MySQL) dan periksa DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD di .env.');
        }

        $size = $this->databaseSize();

        return $this->check(
            'database',
            'Database',
            number_format($milliseconds, 1, ',', '.').' ms',
            trim(config('database.default').($size !== null ? ' · '.$this->bytes($size, 1) : '')),
            $milliseconds < 50 ? 'good' : ($milliseconds < 300 ? 'warn' : 'bad'),
            $milliseconds < 50 ? null : 'Database lambat menjawab: tutup aplikasi berat di komputer server, atau periksa disk yang hampir penuh.',
        );
    }

    /**
     * Where the cache runs: it keeps the rate limits of signing in and of every exam page. Redis
     * that is off is taken over by the database when the cache is the "failover" store (slower);
     * a cache on Redis alone stops signing in and exams. Before an exam, the configuration and
     * routes should come from the framework caches (exam:optimize), not be read on every request.
     *
     * @return array{key: string, label: string, value: string, detail: string|null, tone: 'good'|'warn'|'bad', hint: string|null}
     */
    protected function cache(): array
    {
        $store = (string) config('cache.default');
        $isFailover = config("cache.stores.{$store}.driver") === 'failover';
        $primaryStore = $isFailover ? (string) (config("cache.stores.{$store}.stores")[0] ?? '') : $store;
        $driver = (string) config("cache.stores.{$primaryStore}.driver", $primaryStore);
        $details = [];

        if ($driver === 'redis') {
            try {
                $started = hrtime(true);
                Redis::connection(config("cache.stores.{$primaryStore}.connection", 'cache'))->ping();
                $details[] = number_format((hrtime(true) - $started) / 1_000_000, 1, ',', '.').' ms';
            } catch (Throwable) {
                return $this->check(
                    'cache',
                    'Cache',
                    'Redis mati',
                    $isFailover ? 'sementara memakai database, lebih lambat' : null,
                    $isFailover ? 'warn' : 'bad',
                    'Nyalakan Redis di komputer server: brew services start redis (Linux: sudo systemctl start redis-server).'
                        .($isFailover ? '' : ' Selama Redis mati, login dan halaman ujian gagal dibuka.'),
                );
            }
        }

        $isFrameworkCached = app()->configurationIsCached() && app()->routesAreCached();
        $details[] = $isFrameworkCached ? 'konfigurasi dan routing di-cache' : 'konfigurasi dan routing dibaca ulang tiap permintaan';
        $needsFrameworkCache = ! $isFrameworkCached && app()->environment('production');

        return $this->check(
            'cache',
            'Cache',
            match ($driver) {
                'redis' => 'Redis',
                'database' => 'Database',
                'file' => 'Berkas',
                'array' => 'Memori',
                default => ucfirst($driver),
            },
            implode(' · ', $details),
            $needsFrameworkCache ? 'warn' : 'good',
            $needsFrameworkCache ? 'Sebelum ujian jalankan php artisan exam:optimize, agar konfigurasi dan routing tidak dibaca ulang di setiap permintaan.' : null,
        );
    }

    /**
     * The address of the server on the internet, through a Cloudflare quick tunnel: it changes
     * whenever the tunnel starts again, so it is read from the tunnel itself. Left out when the
     * server is only opened on the school network.
     *
     * @return array{key: string, label: string, value: string, detail: string|null, tone: 'good'|'warn'|'bad', hint: string|null}|null
     */
    protected function online(): ?array
    {
        if (! $this->onlineAddress->isConfigured()) {
            return null;
        }

        $url = $this->onlineAddress->url(fresh: true);

        if ($url === null) {
            return $this->check(
                'online',
                'Akses online',
                'Tunnel mati',
                'server hanya dapat dibuka di jaringan sekolah',
                'warn',
                'Di Terminal komputer server: launchctl bootstrap gui/$(id -u) ~/Library/LaunchAgents/com.alsenform.tunnel.plist (Cloudflare Tunnel). Alamat online akan berganti. Tidak dipakai lagi? Kosongkan ONLINE_TUNNEL_METRICS di .env.',
            );
        }

        return $this->check(
            'online',
            'Akses online',
            'Menyala',
            $url,
            'good',
            'Alamat ini berganti setiap kali tunnel atau komputer server dijalankan ulang: bagikan tautan dari sini.',
        );
    }

    /**
     * @return array{key: string, label: string, value: string, detail: string|null, tone: 'good'|'warn'|'bad', hint: string|null}
     */
    protected function exams(): array
    {
        $working = QuizSession::query()
            ->whereNotNull('started_at')
            ->whereNull('submitted_at')
            ->where('last_seen_at', '>=', now()->subSeconds(self::WORKING_WITHIN_SECONDS))
            ->count();
        $unsaved = QuizSession::query()
            ->whereNotNull('started_at')
            ->whereNull('submitted_at')
            ->where('unsynced_since', '<', now()->subSeconds(QuizSession::UNSAVED_AFTER_SECONDS))
            ->where('last_seen_at', '>=', now()->subSeconds(self::WORKING_WITHIN_SECONDS))
            ->count();

        return $this->check(
            'exams',
            'Siswa mengerjakan',
            (string) $working,
            $unsaved > 0 ? "{$unsaved} siswa jawabannya belum sampai ke server lebih dari 2 menit" : 'semua jawaban sampai ke server',
            $unsaved > 0 ? 'warn' : 'good',
            $unsaved > 0 ? 'Buka Peta Kelas ujiannya (tab Keamanan) untuk melihat siapa, lalu periksa Wi-Fi siswa itu.' : null,
        );
    }

    /**
     * @return array{key: string, label: string, value: string, detail: string|null, tone: 'good'|'warn'|'bad', hint: string|null}
     */
    protected function serverErrors(): array
    {
        $open = ServerError::query()->whereNull('resolved_at')->count();
        $lastHour = ActivityLog::query()->where('event', ActivityLog::SERVER_ERROR)->where('created_at', '>=', now()->subHour())->count();

        return $this->check(
            'server_errors',
            'Galat server',
            $open > 0 ? "{$open} belum selesai" : 'Tidak ada',
            "{$lastHour} kejadian dalam 1 jam terakhir",
            $lastHour >= 10 ? 'bad' : ($open > 0 ? 'warn' : 'good'),
            $open > 0 ? 'Buka Galat Server untuk melihat apa yang terjadi dan siapa yang terkena.' : null,
        );
    }

    /**
     * The files of the exams (media, students' uploads and recordings), copied with the database.
     *
     * @return array{key: string, label: string, value: string, detail: string|null, tone: 'good'|'warn'|'bad', hint: string|null}
     */
    protected function fileBackup(): array
    {
        $latest = $this->fileBackup->latest();
        $maxAgeHours = (int) config('maintenance.backup.max_age_hours');

        if ($latest === null) {
            return $this->check('file_backup', 'Backup berkas', 'Belum ada', null, 'bad', 'Gambar, audio soal, serta berkas dan rekaman jawaban siswa tidak ada di backup database. Jalankan php artisan files:backup di komputer server (lan:serve juga membuatnya setiap hari).');
        }

        $isStale = $latest['finishedAt']->lt(now()->subHours($maxAgeHours));

        return $this->check(
            'file_backup',
            'Backup berkas',
            (string) DisplayTime::ago($latest['finishedAt']),
            $latest['files'].' berkas · '.$this->bytes($latest['bytes'], 1),
            $isStale ? 'bad' : 'good',
            $isStale ? "Backup berkas terakhir lebih dari {$maxAgeHours} jam: jalankan php artisan files:backup." : null,
        );
    }

    /**
     * @return array{key: string, label: string, value: string, detail: string|null, tone: 'good'|'warn'|'bad', hint: string|null}
     */
    protected function backup(): array
    {
        $latest = $this->backup->latest();
        $maxAgeHours = (int) config('maintenance.backup.max_age_hours');

        if ($latest === null) {
            return $this->check('backup', 'Backup database', 'Belum ada', null, 'bad', 'Jalankan php artisan db:backup di komputer server (lan:serve juga membuatnya otomatis setiap hari).');
        }

        $isStale = $latest['created_at']->lt(now()->subHours($maxAgeHours));

        return $this->check(
            'backup',
            'Backup database',
            (string) DisplayTime::ago($latest['created_at']),
            $latest['name'].' · '.$this->bytes($latest['size'], 1).' · '.count($this->backup->all()).' salinan',
            $isStale ? 'bad' : 'good',
            $isStale ? "Backup terakhir lebih dari {$maxAgeHours} jam: jalankan php artisan db:backup." : null,
        );
    }

    /**
     * @return array{key: string, label: string, value: string, detail: string|null, tone: 'good'|'warn'|'bad', hint: string|null}
     */
    protected function disk(): array
    {
        $free = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());

        if ($free === false || $total === false || $total <= 0) {
            return $this->check('disk', 'Ruang disk', 'Tidak diketahui', null, 'warn', null);
        }

        $percent = $free / $total * 100;
        $tone = $free < 1024 ** 3 || $percent < 5 ? 'bad' : ($free < 5 * 1024 ** 3 || $percent < 10 ? 'warn' : 'good');

        return $this->check(
            'disk',
            'Ruang disk',
            $this->bytes($free, 1).' kosong',
            'dari '.$this->bytes($total, 1).' ('.number_format($percent, 0).'% kosong)',
            $tone,
            $tone === 'good' ? null : 'Disk hampir penuh: database tidak dapat menyimpan jawaban. Hapus berkas besar yang tidak dipakai (video, unduhan) di komputer server.',
        );
    }

    /**
     * @return array{key: string, label: string, value: string, detail: string|null, tone: 'good'|'warn'|'bad', hint: string|null}
     */
    protected function migrations(): array
    {
        try {
            $pending = count($this->pendingMigrations->names());
        } catch (Throwable) {
            return $this->check('migrations', 'Struktur database', 'Tidak dapat diperiksa', null, 'warn', null);
        }

        return $this->check(
            'migrations',
            'Struktur database',
            $pending > 0 ? "{$pending} pembaruan tertunda" : 'Terbaru',
            null,
            $pending > 0 ? 'bad' : 'good',
            $pending > 0 ? $this->updateHint('Jalankan ulang php artisan lan:serve (memperbarui database otomatis), atau php artisan migrate --force.') : null,
        );
    }

    /**
     * @return array{key: string, label: string, value: string, detail: string|null, tone: 'good'|'warn'|'bad', hint: string|null}
     */
    protected function build(): array
    {
        $isMissing = ! is_file($this->assetBuild->manifestPath());
        $isOutdated = ! $isMissing && $this->assetBuild->isOutdated();

        return $this->check(
            'build',
            'Tampilan (build)',
            $isMissing ? 'Belum di-build' : ($isOutdated ? 'Lebih lama dari kode' : 'Sesuai kode terbaru'),
            $this->commit(),
            $isMissing ? 'bad' : ($isOutdated ? 'warn' : 'good'),
            $isMissing || $isOutdated ? $this->updateHint('Jalankan npm run build, lalu jalankan ulang server.') : null,
        );
    }

    /**
     * The local CI/CD: whether the code of this folder passed php artisan ci:run, and the last
     * php artisan deploy. A failure is a warning: the server keeps running what it runs.
     *
     * @return array{key: string, label: string, value: string, detail: string|null, tone: 'good'|'warn'|'bad', hint: string|null}
     */
    protected function cicd(): array
    {
        $latest = $this->ci->latest();
        $deploy = $this->deploy->latest();
        $watching = $this->watch->state();
        $automatic = $this->watch->isInstalled()
            ? 'otomatis menyala'.(isset($watching['message']) ? ': '.$watching['message'] : '')
            : 'otomatis mati (php artisan ci:auto)';

        if ($latest === null && $deploy === null) {
            return $this->check('cicd', 'CI/CD lokal', 'Belum pernah dijalankan', $automatic, 'warn', 'Di terminal server: php artisan ci:run untuk mengetes kode, lalu php artisan deploy untuk memasangnya.');
        }

        // git reads the folder: done once in a while, not on every refresh of this page.
        $tree = rescue(fn (): ?string => Cache::remember('cicd:working-tree', 30, fn (): string => $this->ci->workingCopy()['tree']), null, report: false);
        $passed = $tree !== null ? $this->ci->passedRun($tree) : null;

        [$value, $tone, $hint] = match (true) {
            $passed !== null => ['Kode sekarang lolos', 'good', null],
            $this->ci->isRunning() => ['Sedang mengetes', 'warn', null],
            $latest !== null && $latest['tree'] === $tree && $latest['status'] === 'failed' => ['Gagal', 'warn', 'Lihat php artisan ci:status, perbaiki, lalu php artisan ci:run.'],
            default => ['Ada perubahan belum dites', 'warn', 'Jalankan php artisan ci:run, lalu php artisan deploy.'],
        };

        $details = array_filter([
            $latest !== null ? 'CI terakhir '.$this->outcome($latest['status']).' '.DisplayTime::format(Carbon::parse($latest['started_at']), 'j M H:i') : null,
            $deploy !== null ? 'deploy '.(($deploy['trigger'] ?? 'manual') === 'auto' ? 'otomatis ' : '').$this->outcome($deploy['status']).' '.DisplayTime::format(Carbon::parse($deploy['started_at']), 'j M H:i') : null,
            $automatic,
        ]);

        return $this->check('cicd', 'CI/CD lokal', $value, $details === [] ? null : implode(' · ', $details), $tone, $hint);
    }

    protected function outcome(string $status): string
    {
        return match ($status) {
            'passed' => 'lolos',
            'failed' => 'gagal',
            'running' => 'berjalan',
            default => 'terputus',
        };
    }

    /**
     * @return array{key: string, label: string, value: string, detail: string|null, tone: 'good'|'warn'|'bad', hint: string|null}
     */
    protected function environment(): array
    {
        $isDebug = (bool) config('app.debug');
        $isProduction = app()->environment('production');
        $workers = (int) (getenv('PHP_CLI_SERVER_WORKERS') ?: 0);

        return $this->check(
            'environment',
            'Mode aplikasi',
            $isProduction && ! $isDebug ? 'Produksi' : ($isDebug ? 'Debug menyala' : 'Bukan produksi'),
            'PHP '.PHP_VERSION.($workers > 0 ? " · {$workers} worker" : '').' · memori '.ini_get('memory_limit'),
            $isProduction && ! $isDebug ? 'good' : 'warn',
            $isProduction && ! $isDebug ? null : 'Untuk ujian, isi APP_ENV=production dan APP_DEBUG=false di .env (php artisan exam:optimize --production).',
        );
    }

    /**
     * The admin account of the example data still has the password that is written in the source
     * code. Left out when there is no such account.
     *
     * @return array{key: string, label: string, value: string, detail: string|null, tone: 'good'|'warn'|'bad', hint: string|null}|null
     */
    protected function sampleAdmin(): ?array
    {
        $admin = User::query()->admins()->where('email', DatabaseSeeder::ADMIN_EMAIL)->first();

        if ($admin === null || ! Hash::check(DatabaseSeeder::ADMIN_PASSWORD, $admin->password)) {
            return null;
        }

        return $this->check(
            'sample_admin',
            'Akun admin bawaan',
            'Kata sandi belum diganti',
            $admin->email,
            'bad',
            'Kata sandi awal akun ini tertulis di kode aplikasi, jadi siapa pun dapat masuk sebagai admin. Ganti sekarang di Pengguna → Ubah Password.',
        );
    }

    /**
     * @return array{key: string, label: string, value: string, detail: string|null, tone: 'good'|'warn'|'bad', hint: string|null}
     */
    protected function logs(): array
    {
        $size = 0;
        foreach (glob(storage_path('logs/*.log')) ?: [] as $file) {
            $size += (int) @filesize($file);
        }

        return $this->check(
            'logs',
            'Berkas log',
            $this->bytes($size, 1),
            'storage/logs',
            $size > 500 * 1024 ** 2 ? 'warn' : 'good',
            $size > 500 * 1024 ** 2 ? 'Log besar sekali: isi LOG_STACK=daily di .env agar log dibagi per hari dan yang lama terhapus sendiri.' : null,
        );
    }

    /**
     * The size of the database in bytes, when the database can tell.
     */
    protected function databaseSize(): ?int
    {
        return rescue(function (): ?int {
            $connection = DB::connection();

            return match ($connection->getDriverName()) {
                'pgsql' => (int) $connection->selectOne('select pg_database_size(current_database()) as size')->size,
                'mysql', 'mariadb' => (int) $connection->selectOne('select sum(data_length + index_length) as size from information_schema.tables where table_schema = database()')->size,
                'sqlite' => is_file((string) $connection->getDatabaseName()) ? (int) filesize((string) $connection->getDatabaseName()) : null,
                default => null,
            };
        }, null, report: false);
    }

    /**
     * The commit of the code this server runs, when it is a git checkout.
     */
    protected function commit(): ?string
    {
        $commit = trim((string) @shell_exec('git -C '.escapeshellarg(base_path()).' log -1 --format="%h %cd" --date=short 2>/dev/null'));

        return $commit !== '' ? "kode {$commit}" : null;
    }

    /**
     * A size as read by people: 1,5 GB, 820 MB, 12 KB.
     */
    protected function bytes(int|float $bytes, int $precision = 1): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $unit = 0;

        while ($bytes >= 1024 && $unit < count($units) - 1) {
            $bytes /= 1024;
            $unit++;
        }

        return number_format($bytes, $unit === 0 ? 0 : $precision, ',', '.').' '.$units[$unit];
    }

    protected function updateHint(string $hint): string
    {
        return config('server.is_package') ? 'Jalankan lagi ./install.sh di komputer server.' : $hint;
    }

    /**
     * @param  'good'|'warn'|'bad'  $tone
     * @return array{key: string, label: string, value: string, detail: string|null, tone: 'good'|'warn'|'bad', hint: string|null}
     */
    protected function check(string $key, string $label, string $value, ?string $detail, string $tone, ?string $hint): array
    {
        if ($hint !== null && config('server.is_package')) {
            $hint = str_replace([' (lan:serve juga membuatnya otomatis setiap hari)', ' (lan:serve juga membuatnya setiap hari)', 'php artisan '], ['', '', 'docker exec falcon-forms-web-1 php artisan '], $hint);
        }

        return compact('key', 'label', 'value', 'detail', 'tone', 'hint');
    }
}
