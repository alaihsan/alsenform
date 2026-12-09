<?php

namespace App\Services;

use App\Models\QuizSession;
use App\Support\PendingMigrations;
use Closure;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Local CD: puts the code of this folder live once it passed the local CI. PHP is read again on
 * every request, so what changes is the rest: the bundle of the pages, built beside the one the
 * server gives and swapped in by its manifest (the old files stay, so exam pages already open keep
 * working), the database (backed up first) and, when asked, lan:serve itself.
 */
class LocalDeploy
{
    /**
     * The steps of a deploy, in order.
     *
     * @var array<string, string>
     */
    public const STEPS = [
        'ci' => 'CI lolos untuk kode ini',
        'exams' => 'Ujian yang sedang berjalan',
        'build' => 'Build tampilan',
        'assets' => 'Menambah file tampilan baru',
        'migrate' => 'Struktur database',
        'manifest' => 'Mengganti manifest tampilan',
        'caches' => 'Cache rute & konfigurasi',
        'restart' => 'Menjalankan ulang server',
        'health' => 'Server menjawab',
    ];

    /** The three files of a manifest: the server sends the compressed ones when it can. */
    public const MANIFEST_FILES = ['manifest.json', 'manifest.json.br', 'manifest.json.gz'];

    /** Deploy records kept. */
    public const KEEP = 50;

    /** The entry of the pages: the login page loads it, so it shows which bundle the server gives. */
    public const ENTRY = 'resources/js/app.ts';

    public function __construct(
        protected LocalCi $ci,
        protected PendingMigrations $pendingMigrations,
    ) {}

    /**
     * @param  bool  $restart  Run lan:serve again (its own code, such as the daily maintenance, changed).
     * @param  bool  $force  Go on while students are working, even when the database changes or the server restarts.
     * @param  (Closure(array<string, mixed>): void)|null  $onStep  told of each step as it ends
     * @param  (Closure(array<string, mixed>): void)|null  $onCiStep  told of each step of the CI run, when one is needed
     * @param  string  $trigger  manual (php artisan deploy) or auto (a commit, by php artisan ci:watch)
     * @return array<string, mixed>
     */
    public function run(bool $restart = false, bool $force = false, ?Closure $onStep = null, ?Closure $onCiStep = null, string $trigger = 'manual'): array
    {
        $deploy = [
            'id' => now()->format('Ymd-His').'-'.Str::lower(Str::random(4)),
            'trigger' => $trigger,
            'status' => 'running',
            'started_at' => now()->toIso8601String(),
            'finished_at' => null,
            'tree' => null,
            'commit' => null,
            'ci_run' => null,
            'backup' => null,
            'steps' => collect(self::STEPS)
                ->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label, 'status' => 'pending', 'summary' => null])
                ->values()
                ->all(),
        ];
        $swappedFrom = null;

        $finish = function (string $key, string $status, string $summary) use (&$deploy, $onStep): void {
            $index = array_search($key, array_keys(self::STEPS), true);
            $deploy['steps'][$index] = [...$deploy['steps'][$index], 'status' => $status, 'summary' => $summary];
            $this->save($deploy);
            if ($onStep) {
                $onStep($deploy['steps'][$index]);
            }
        };

        try {
            // 1. Only code that passed the CI goes live.
            $code = $this->ci->workingCopy();
            $deploy['tree'] = $code['tree'];
            $deploy['commit'] = $code['commit'];
            $run = $this->ci->run($code, 'deploy', false, $onCiStep);
            $deploy['ci_run'] = $run['id'];
            if ($run['status'] !== 'passed') {
                $failed = collect($run['steps'])->firstWhere('status', 'failed');
                throw new DeployStopped('ci', 'CI gagal di '.($failed['label'] ?? 'salah satu langkah').': '.($failed['summary'] ?? '').' Lihat php artisan ci:status.');
            }
            $finish('ci', 'passed', ($run['reused'] ?? false) ? "Sudah lolos sebelumnya ({$run['id']})" : "Lolos ({$run['id']}, ".$this->seconds($run['seconds'] ?? 0).')');

            // 2. A new bundle is safe during an exam; a database change or a restart waits for it to end.
            $working = $this->workingExams();
            $pending = rescue(fn (): array => $this->pendingMigrations->names(), [], report: false);
            if ($working > 0 && ($pending !== [] || $restart) && ! $force) {
                throw new DeployStopped('exams', "{$working} siswa sedang mengerjakan ujian, dan deploy ini ".($pending !== [] ? 'mengubah struktur database' : 'menjalankan ulang server').'. Tunggu ujian selesai, atau jalankan lagi dengan --force.');
            }
            $finish('exams', 'passed', $working === 0 ? 'Tidak ada siswa yang sedang mengerjakan' : "{$working} siswa mengerjakan: halaman yang terbuka tetap berjalan");

            // 3. The bundle, built beside the one the server gives.
            $release = $this->ci->path('release');
            File::ensureDirectoryExists($release);
            $build = Process::path(base_path())->timeout(900)->run(['nice', '-n', '10', 'npx', 'vite', 'build', '--outDir', $release, '--emptyOutDir']);
            if (! $build->successful() || ! is_file($release.'/manifest.json')) {
                throw new DeployStopped('build', 'Build gagal: '.Str::limit(trim($build->errorOutput() ?: $build->output()), 300));
            }
            $finish('build', 'passed', 'Build selesai');

            // 4. New files beside the old ones: an exam page opened before still loads its own.
            $added = $this->addAssets($release);
            $finish('assets', 'passed', $added === 0 ? 'Tidak ada file baru' : "{$added} file baru ditambahkan (file lama tetap ada)");

            // 5. The database, backed up first.
            if ($pending === []) {
                $finish('migrate', 'skipped', 'Tidak ada pembaruan');
            } else {
                $this->artisan('db:backup', 'Backup database sebelum pembaruan gagal; database tidak diubah.', 'migrate');
                $this->artisan('migrate --force', 'Pembaruan database gagal. Backup database ada di storage/app/backups.', 'migrate');
                $finish('migrate', 'passed', count($pending).' pembaruan dijalankan (database di-backup dulu)');
            }

            // 6. The manifest says which files are the pages now.
            $current = $this->publicBuild('manifest.json');
            if (is_file($current) && hash_file('sha256', $current) === hash_file('sha256', $release.'/manifest.json')) {
                $finish('manifest', 'skipped', 'Tampilan sudah yang terbaru');
            } else {
                $this->assertComplete($release.'/manifest.json');
                $deploy['backup'] = $swappedFrom = $this->backupManifest();
                $this->swapManifest($release);
                $finish('manifest', 'passed', 'Diganti; manifest lama di '.$this->relative($swappedFrom));
            }

            // 7. Cached routes and configuration would keep the old ones.
            $cached = array_filter([
                'route:cache' => app()->routesAreCached(),
                'config:cache' => app()->configurationIsCached(),
            ]);
            foreach (array_keys($cached) as $command) {
                $this->artisan($command, "php artisan {$command} gagal.", 'caches');
            }
            $finish('caches', $cached === [] ? 'skipped' : 'passed', $cached === [] ? 'Tidak di-cache: perubahan PHP langsung berlaku' : implode(' dan ', array_keys($cached)).' diperbarui');

            // 8. lan:serve keeps the code it started with (its daily maintenance, its workers).
            if ($restart) {
                $kickstart = Process::timeout(60)->run(['launchctl', 'kickstart', '-k', 'gui/'.posix_getuid().'/'.config('cicd.lan_agent')]);
                if (! $kickstart->successful()) {
                    throw new DeployStopped('restart', 'Server tidak bisa dijalankan ulang: '.trim($kickstart->errorOutput() ?: $kickstart->output()));
                }
                $finish('restart', 'passed', 'lan:serve dijalankan ulang');
            } else {
                $finish('restart', 'skipped', 'Tidak diminta (pakai --restart bila kode lan:serve berubah)');
            }

            // 9. The server answers, with the new pages.
            $problem = $this->healthProblem($release.'/manifest.json', $restart);
            if ($problem !== null) {
                if ($swappedFrom !== null) {
                    $this->restoreManifest($swappedFrom);
                    $problem .= ' Manifest lama sudah dikembalikan.';
                }
                throw new DeployStopped('health', $problem);
            }
            $finish('health', 'passed', 'Server menjawab dengan tampilan baru');

            $deploy['status'] = 'passed';
        } catch (DeployStopped $stopped) {
            $finish($stopped->step, 'failed', $stopped->getMessage());
            $deploy['status'] = 'failed';
        } catch (Throwable $exception) {
            $step = collect($deploy['steps'])->firstWhere('status', 'pending')['key'] ?? 'health';
            $finish($step, 'failed', $exception->getMessage());
            $deploy['status'] = 'failed';
        }

        foreach ($deploy['steps'] as $index => $step) {
            if ($step['status'] === 'pending') {
                $deploy['steps'][$index] = [...$step, 'status' => 'skipped', 'summary' => 'Tidak dijalankan'];
            }
        }
        $deploy['finished_at'] = now()->toIso8601String();
        $this->save($deploy);

        return $deploy;
    }

    /**
     * Put a manifest backed up by a deploy back: the pages as they were before it.
     *
     * @return string The backup used.
     */
    public function rollback(?string $backup = null): string
    {
        $backups = $this->manifestBackups();
        $directory = $backup === null ? ($backups[0] ?? null) : collect($backups)->first(fn (string $path): bool => basename($path) === basename($backup));

        if ($directory === null || ! is_file($directory.'/manifest.json')) {
            throw new RuntimeException($backup === null ? 'Belum ada backup manifest.' : "Backup manifest {$backup} tidak ditemukan.");
        }

        $this->assertComplete($directory.'/manifest.json');
        $this->restoreManifest($directory);

        return $directory;
    }

    /**
     * The folders of the manifests backed up, newest first.
     *
     * @return list<string>
     */
    public function manifestBackups(): array
    {
        $directories = glob(rtrim((string) config('cicd.manifest_backups'), '/').'/build-manifest-*', GLOB_ONLYDIR) ?: [];
        rsort($directories);

        return $directories;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function latest(): ?array
    {
        return $this->deploys(1)[0] ?? null;
    }

    /**
     * The latest deploy of exactly this code, whatever came of it.
     *
     * @return array<string, mixed>|null
     */
    public function latestFor(string $tree): ?array
    {
        return collect($this->deploys(self::KEEP))->first(fn (array $deploy): bool => ($deploy['tree'] ?? null) === $tree);
    }

    /**
     * The deploys, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function deploys(int $limit = 10): array
    {
        $files = glob($this->ci->path('deploys/*.json')) ?: [];
        rsort($files);

        return collect(array_slice($files, 0, $limit))
            ->map(fn (string $file): ?array => json_decode((string) @file_get_contents($file), true) ?: null)
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Students working on an exam now: a page in touch within the last minute.
     */
    public function workingExams(): int
    {
        return rescue(fn (): int => QuizSession::query()
            ->whereNotNull('started_at')
            ->whereNull('submitted_at')
            ->where('last_seen_at', '>=', now()->subSeconds(ServerHealth::WORKING_WITHIN_SECONDS))
            ->count(), 0, report: false);
    }

    protected function publicBuild(string $path = ''): string
    {
        $root = rtrim((string) config('cicd.public_build'), '/');

        return $path === '' ? $root : $root.'/'.$path;
    }

    /**
     * Copies the files of the new bundle that the server does not have yet; never replaces one.
     */
    protected function addAssets(string $release): int
    {
        $added = 0;
        File::ensureDirectoryExists($this->publicBuild('assets'));

        foreach (File::files($release.'/assets') as $file) {
            $target = $this->publicBuild('assets/'.$file->getFilename());

            if (is_file($target)) {
                if (hash_file('sha256', $target) !== hash_file('sha256', $file->getPathname())) {
                    throw new DeployStopped('assets', "File {$file->getFilename()} sudah ada dengan isi lain; tidak ditimpa.");
                }

                continue;
            }

            File::copy($file->getPathname(), $target.'.tmp');
            rename($target.'.tmp', $target);
            $added++;
        }

        return $added;
    }

    /**
     * Every file a manifest names must be in the bundle of the server.
     */
    protected function assertComplete(string $manifestPath): void
    {
        $manifest = json_decode((string) file_get_contents($manifestPath), true);

        if (! is_array($manifest) || ! isset($manifest[self::ENTRY]['file'])) {
            throw new DeployStopped('manifest', 'Manifest tidak terbaca: '.$this->relative($manifestPath));
        }

        $missing = collect($manifest)
            ->flatMap(fn (array $entry): array => [$entry['file'] ?? null, ...($entry['css'] ?? []), ...($entry['assets'] ?? [])])
            ->filter()
            ->reject(fn (string $file): bool => is_file($this->publicBuild($file)))
            ->values();

        if ($missing->isNotEmpty()) {
            throw new DeployStopped('manifest', $missing->count().' file tampilan tidak ada di public/build, misalnya '.$missing->first().'. Manifest tidak diganti.');
        }
    }

    protected function backupManifest(): string
    {
        $directory = rtrim((string) config('cicd.manifest_backups'), '/').'/build-manifest-'.now()->format('Ymd-His');
        File::ensureDirectoryExists($directory);

        foreach (self::MANIFEST_FILES as $name) {
            if (is_file($this->publicBuild($name))) {
                File::copy($this->publicBuild($name), $directory.'/'.$name);
            }
        }

        return $directory;
    }

    /**
     * The manifest of the new bundle in place, file by file under another name first and then
     * renamed: a page never reads half a manifest. A compressed copy the new one lacks goes.
     */
    protected function swapManifest(string $from): void
    {
        foreach (self::MANIFEST_FILES as $name) {
            $target = $this->publicBuild($name);

            if (is_file($from.'/'.$name)) {
                File::copy($from.'/'.$name, $target.'.tmp');
                rename($target.'.tmp', $target);
            } elseif (is_file($target)) {
                File::delete($target);
            }
        }
    }

    protected function restoreManifest(string $backup): void
    {
        $this->swapManifest($backup);
    }

    /**
     * Why the server does not answer with the bundle of this manifest, or null when it does.
     */
    protected function healthProblem(string $manifestPath, bool $restarted): ?string
    {
        $entry = (string) (json_decode((string) file_get_contents($manifestPath), true)[self::ENTRY]['file'] ?? '');
        $url = rtrim((string) config('cicd.server_url'), '/');
        $deadline = microtime(true) + ($restarted ? (int) config('cicd.restart_wait', 90) : (int) config('cicd.health_wait', 15));
        $problem = "Server {$url} tidak menjawab.";

        do {
            try {
                $up = Http::timeout(5)->get($url.'/up');
                if (! $up->successful()) {
                    $problem = "Server {$url} menjawab /up dengan status {$up->status()}.";
                } elseif (! str_contains(Http::timeout(10)->get($url.'/login')->body(), '/build/'.$entry)) {
                    $problem = "Halaman masuk belum memuat tampilan baru ({$entry}).";
                } else {
                    return null;
                }
            } catch (Throwable $exception) {
                $problem = "Server {$url} tidak menjawab: ".Str::limit($exception->getMessage(), 150);
            }

            if (microtime(true) < $deadline) {
                sleep(2);
            }
        } while (microtime(true) < $deadline);

        return $problem;
    }

    protected function artisan(string $command, string $failure, string $step): void
    {
        $result = Process::path(base_path())->timeout(900)->run([PHP_BINARY, 'artisan', ...explode(' ', $command), '--no-interaction']);

        if (! $result->successful()) {
            throw new DeployStopped($step, $failure.' '.Str::limit(trim(preg_replace('/\e\[[0-9;]*m/', '', $result->errorOutput() ?: $result->output()) ?? ''), 300));
        }
    }

    /**
     * @param  array<string, mixed>  $deploy
     */
    protected function save(array $deploy): void
    {
        File::ensureDirectoryExists($this->ci->path('deploys'));
        $file = $this->ci->path("deploys/{$deploy['id']}.json");
        File::put($file.'.tmp', (string) json_encode($deploy, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        rename($file.'.tmp', $file);

        $files = glob($this->ci->path('deploys/*.json')) ?: [];
        rsort($files);
        File::delete(array_slice($files, self::KEEP));
    }

    protected function relative(string $path): string
    {
        return Str::after($path, base_path().'/');
    }

    protected function seconds(float|int $seconds): string
    {
        return $seconds >= 60 ? floor($seconds / 60).' mnt '.((int) $seconds % 60).' dtk' : round($seconds).' dtk';
    }
}
