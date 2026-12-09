<?php

namespace App\Services;

use Closure;
use Dotenv\Dotenv;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Local CI: the checks GitHub Actions used to run, on this computer. This folder is the school's
 * exam server, so the code is copied to storage/ci/workspace and checked there: the tests rewrite
 * .env, caches and files, which must never happen to the server. The copy has its own .env, with
 * an in-memory SQLite database, and none of the server's settings reach it.
 *
 * A run checks one tree of the code: the folder as it is now (uncommitted work included), or a
 * commit. A tree that passed once is not checked again: a commit made of exactly that code, its
 * push and its deploy use the same run.
 */
class LocalCi
{
    /**
     * The steps of a run, in order.
     *
     * @var array<string, string>
     */
    public const STEPS = [
        'prepare' => 'Menyiapkan salinan kode',
        'pint' => 'Gaya kode PHP (Pint)',
        'eslint' => 'Lint JavaScript (ESLint)',
        'prettier' => 'Format tampilan (Prettier)',
        'build' => 'Build tampilan (Vite)',
        'tests' => 'Tes otomatis (Pest)',
    ];

    /** The longest a run waits for the one before it, in seconds. */
    public const WAIT_SECONDS = 1800;

    /**
     * Server settings that never reach the copy, whatever .env says: the copy reads its own .env.
     */
    protected const SERVER_SETTINGS = [
        'APP_ENV', 'APP_KEY', 'APP_URL', 'DB_CONNECTION', 'DB_URL', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME',
        'DB_PASSWORD', 'CACHE_STORE', 'SESSION_DRIVER', 'QUEUE_CONNECTION', 'REDIS_HOST', 'REDIS_PASSWORD', 'MAIL_MAILER',
    ];

    /**
     * A folder or file of the CI (storage/ci unless CI_PATH says otherwise).
     */
    public function path(string $path = ''): string
    {
        $root = rtrim((string) config('cicd.path'), DIRECTORY_SEPARATOR);

        return $path === '' ? $root : $root.DIRECTORY_SEPARATOR.ltrim($path, DIRECTORY_SEPARATOR);
    }

    /**
     * The copy of the code the checks run in.
     */
    public function workspace(): string
    {
        return $this->path('workspace');
    }

    /**
     * The code in this folder now: committed, changed and new files, not the ignored ones.
     *
     * @return array{tree: string, commit: string|null, source: 'working'|'commit'}
     */
    public function workingCopy(): array
    {
        File::ensureDirectoryExists($this->path('tmp'));
        $index = $this->path('tmp/index-'.Str::random(10));
        $realIndex = trim($this->git(['rev-parse', '--git-path', 'index']));
        $realIndex = str_starts_with($realIndex, DIRECTORY_SEPARATOR) ? $realIndex : base_path($realIndex);

        try {
            // A copy of git's index, so git only reads the files that changed. The real index (what
            // is staged for the next commit) is never touched.
            if (is_file($realIndex)) {
                File::copy($realIndex, $index);
            } else {
                $this->git(['read-tree', 'HEAD'], $index);
            }
            $this->git(['add', '--all'], $index);
            $tree = trim($this->git(['write-tree'], $index));
        } finally {
            File::delete($index);
        }

        return ['tree' => $tree, 'commit' => $this->headCommit(), 'source' => 'working'];
    }

    /**
     * The code of a commit (HEAD, a branch name or a hash).
     *
     * @return array{tree: string, commit: string|null, source: 'working'|'commit'}
     */
    public function commit(string $reference): array
    {
        $commit = trim($this->git(['rev-parse', '--verify', $reference.'^{commit}']));

        return ['tree' => trim($this->git(['rev-parse', $commit.'^{tree}'])), 'commit' => $commit, 'source' => 'commit'];
    }

    /**
     * Check the code, one run at a time: a run started while another one runs waits for it.
     *
     * @param  array{tree: string, commit: string|null, source: 'working'|'commit'}  $code
     * @param  (Closure(array<string, mixed>): void)|null  $onStep  told of each step as it ends
     * @return array<string, mixed> The run, or the earlier run that passed for this code (with "reused").
     */
    public function run(array $code, string $trigger = 'manual', bool $again = false, ?Closure $onStep = null): array
    {
        $lock = $this->lock();

        try {
            $this->markInterrupted();

            if (! $again && ($passed = $this->passedRun($code['tree'])) !== null) {
                return [...$passed, 'reused' => true];
            }

            $run = $this->start($code, $trigger);
            $isPrepared = false;

            foreach (array_keys(self::STEPS) as $index => $key) {
                if ($key !== 'prepare' && ! $isPrepared) {
                    $run['steps'][$index]['status'] = 'skipped';
                    $run['steps'][$index]['summary'] = 'Dilewati: salinan kode belum siap.';
                } else {
                    $startedAt = microtime(true);
                    File::append($this->logPath($run['id']), "\n===== ".self::STEPS[$key]." =====\n");
                    [$isPassed, $summary] = $key === 'prepare' ? $this->prepare($run) : $this->check($key, $run['id']);
                    $run['steps'][$index] = [
                        ...$run['steps'][$index],
                        'status' => $isPassed ? 'passed' : 'failed',
                        'seconds' => round(microtime(true) - $startedAt, 1),
                        'summary' => $summary,
                    ];
                    $isPrepared = $isPrepared || ($key === 'prepare' && $isPassed);
                }

                $this->save($run);
                if ($onStep) {
                    $onStep($run['steps'][$index]);
                }
            }

            $run['status'] = collect($run['steps'])->contains('status', 'failed') ? 'failed' : 'passed';
            $run['finished_at'] = now()->toIso8601String();
            $run['seconds'] = round(collect($run['steps'])->sum('seconds'), 1);
            $this->save($run);
            $this->prune();

            return $run;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * The latest run that passed for exactly this code, if any.
     *
     * @return array<string, mixed>|null
     */
    public function passedRun(string $tree): ?array
    {
        return collect($this->runs(500))->first(fn (array $run): bool => $run['status'] === 'passed' && $run['tree'] === $tree);
    }

    /**
     * The latest run that finished (passed or failed) for exactly this code, if any.
     *
     * @return array<string, mixed>|null
     */
    public function finishedRun(string $tree): ?array
    {
        return collect($this->runs(500))->first(fn (array $run): bool => in_array($run['status'], ['passed', 'failed'], true) && $run['tree'] === $tree);
    }

    /**
     * The branch this folder is on, or null when git is not on one.
     */
    public function branch(): ?string
    {
        $branch = trim($this->git(['rev-parse', '--abbrev-ref', 'HEAD']));

        return $branch === '' || $branch === 'HEAD' ? null : $branch;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function latest(): ?array
    {
        return $this->runs(1)[0] ?? null;
    }

    /**
     * The runs, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function runs(int $limit = 10): array
    {
        $files = glob($this->path('runs/*.json')) ?: [];
        rsort($files);

        return collect(array_slice($files, 0, $limit))
            ->map(fn (string $file): ?array => json_decode((string) @file_get_contents($file), true) ?: null)
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $id): ?array
    {
        if (! preg_match('/^[0-9]{8}-[0-9]{6}-[a-z0-9]{4}$/', $id)) {
            return null;
        }

        return json_decode((string) @file_get_contents($this->path("runs/{$id}.json")), true) ?: null;
    }

    public function logPath(string $id): string
    {
        return $this->path("runs/{$id}.log");
    }

    /**
     * A step of a run or a deploy in a line of the terminal: "✓ Gaya kode PHP (Pint) · 14 dtk — ...".
     *
     * @param  array{label: string, status: string, seconds?: float|int|null, summary?: string|null}  $step
     */
    public static function describeStep(array $step): string
    {
        [$icon, $color] = match ($step['status']) {
            'passed' => ['✓', 'green'],
            'failed' => ['✗', 'red'],
            'running' => ['…', 'yellow'],
            default => ['–', 'gray'],
        };
        $seconds = isset($step['seconds']) && $step['seconds'] !== null ? ' · '.round((float) $step['seconds']).' dtk' : '';
        $summary = filled($step['summary'] ?? null) ? ' — '.$step['summary'] : '';

        return "<fg={$color}>{$icon}</> {$step['label']}{$seconds}<fg=gray>{$summary}</>";
    }

    /**
     * Whether a run is checking code now.
     */
    public function isRunning(): bool
    {
        if (! is_file($this->path('ci.lock')) || ($handle = @fopen($this->path('ci.lock'), 'c')) === false) {
            return false;
        }
        $isFree = flock($handle, LOCK_EX | LOCK_NB);
        if ($isFree) {
            flock($handle, LOCK_UN);
        }
        fclose($handle);

        return ! $isFree;
    }

    /**
     * @param  array{tree: string, commit: string|null, source: 'working'|'commit'}  $code
     * @return array<string, mixed>
     */
    protected function start(array $code, string $trigger): array
    {
        $run = [
            'id' => now()->format('Ymd-His').'-'.Str::lower(Str::random(4)),
            'tree' => $code['tree'],
            'commit' => $code['commit'],
            'source' => $code['source'],
            'trigger' => $trigger,
            'status' => 'running',
            'started_at' => now()->toIso8601String(),
            'finished_at' => null,
            'seconds' => null,
            'steps' => collect(self::STEPS)
                ->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label, 'status' => 'pending', 'seconds' => null, 'summary' => null])
                ->values()
                ->all(),
        ];

        File::ensureDirectoryExists($this->path('runs'));
        $what = $code['source'] === 'commit' ? 'commit '.substr((string) $code['commit'], 0, 7) : 'isi folder server (commit '.substr((string) $code['commit'], 0, 7).' + perubahan)';
        File::put($this->logPath($run['id']), "CI lokal {$run['id']}: {$what}, tree {$code['tree']}, dipicu {$trigger}\n");
        $this->save($run);

        return $run;
    }

    /**
     * The copy of the code: the tree from git, the server's vendor and node_modules (cloned, or
     * installed when the lock files differ) and a .env of its own.
     *
     * @param  array<string, mixed>  $run
     * @return array{0: bool, 1: string}
     */
    protected function prepare(array $run): array
    {
        $workspace = $this->workspace();
        $log = $this->logPath($run['id']);

        try {
            File::deleteDirectory($workspace);
            File::ensureDirectoryExists($workspace);

            $this->mustPass($log, 'Mengambil kode dari git', Process::path(base_path())->timeout(300)
                ->run('set -o pipefail; git archive --format=tar '.escapeshellarg($run['tree']).' | tar -x -C '.escapeshellarg($workspace)));

            // An APFS clone of the server's vendor: instant and takes no room until composer changes it.
            if (! Process::timeout(300)->run(['cp', '-cR', base_path('vendor'), $workspace.'/vendor'])->successful()) {
                $this->mustPass($log, 'Menyalin vendor', Process::timeout(900)->run(['cp', '-R', base_path('vendor'), $workspace.'/vendor']));
            }

            File::put($workspace.'/.env', $this->environmentFile($workspace));

            $composer = $this->sameAsServer($workspace, 'composer.lock')
                ? ['composer', 'dump-autoload', '--no-interaction']
                : ['composer', 'install', '--no-interaction', '--no-progress', '--prefer-dist'];
            $this->mustPass($log, implode(' ', $composer), Process::path($workspace)->env($this->environment())->timeout(900)->run($composer));

            if ($this->sameAsServer($workspace, 'package-lock.json') && is_dir(base_path('node_modules'))) {
                symlink(base_path('node_modules'), $workspace.'/node_modules');
            } else {
                $this->mustPass($log, 'npm ci', Process::path($workspace)->env($this->environment())->timeout(900)->run(['npm', 'ci', '--no-audit', '--no-fund']));
            }

            File::put($workspace.'/.ci-tree', $run['tree']);
        } catch (RuntimeException $exception) {
            return [false, $exception->getMessage()];
        }

        return [true, $run['source'] === 'commit' ? 'Commit '.substr((string) $run['commit'], 0, 7) : 'Isi folder server sekarang'];
    }

    /**
     * One check in the copy.
     *
     * @return array{0: bool, 1: string}
     */
    protected function check(string $key, string $id): array
    {
        $php = PHP_BINARY;
        $command = match ($key) {
            'pint' => [$php, 'vendor/bin/pint', '--test'],
            'eslint' => ['npx', 'eslint', '.'],
            'prettier' => ['npx', 'prettier', '--check', 'resources/'],
            // Gentle on the server's processor while students may be taking an exam.
            'build' => ['nice', '-n', '10', 'npx', 'vite', 'build'],
            'tests' => ['nice', '-n', '10', $php, '-d', 'memory_limit='.config('cicd.php_memory_limit'), 'vendor/bin/pest', '--compact', '--colors=never'],
        };
        $environment = $this->environment($key === 'tests' ? ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:'] : []);
        $log = $this->logPath($id);

        $result = Process::path($this->workspace())
            ->env($environment)
            ->timeout((int) config('cicd.step_timeout'))
            ->run($command, function (string $type, string $output) use ($log): void {
                File::append($log, $output);
            });

        return [$result->successful(), $this->summary($key, $result)];
    }

    /**
     * What a step found, in a line.
     */
    protected function summary(string $key, ProcessResult $result): string
    {
        $output = preg_replace('/\e\[[0-9;?]*[A-Za-z]/', '', $result->output()."\n".$result->errorOutput()) ?? '';
        $lines = array_values(array_filter(array_map('trim', explode("\n", $output)), fn (string $line): bool => $line !== ''));
        $last = $lines === [] ? '' : $lines[count($lines) - 1];

        if ($key === 'tests' && preg_match_all('/Tests:\s+(.+)$/m', $output, $matches)) {
            return strtr(trim(end($matches[1])), ['failed' => 'gagal', 'passed' => 'lolos', 'skipped' => 'dilewati', 'assertions' => 'pemeriksaan', 'incomplete' => 'belum lengkap', 'risky' => 'berisiko']);
        }

        if ($result->successful()) {
            return match ($key) {
                'pint' => 'Semua file PHP rapi',
                'eslint' => 'Tidak ada masalah',
                'prettier' => 'Semua file tampilan rapi',
                'build' => collect($lines)->first(fn (string $line): bool => str_contains($line, 'built in')) ?? 'Build berhasil',
                default => $last,
            };
        }

        return match ($key) {
            'eslint' => collect($lines)->first(fn (string $line): bool => str_contains($line, 'problem')) ?? Str::limit($last, 200),
            'prettier' => max(1, collect($lines)->filter(fn (string $line): bool => str_starts_with($line, '[warn] ') && ! str_contains($line, 'Code style issues'))->count()).' file belum rapi (jalankan npx prettier --write pada file itu)',
            'pint' => max(1, collect($lines)->filter(fn (string $line): bool => preg_match('/^[✗⨯]|FAIL/u', $line) === 1)->count()).' file PHP belum rapi (jalankan vendor/bin/pint)',
            default => Str::limit($last !== '' ? $last : 'Gagal (kode keluar '.$result->exitCode().')', 200),
        };
    }

    /**
     * The .env of the copy: .env.example with test settings, never the server's .env.
     */
    protected function environmentFile(string $workspace): string
    {
        $example = is_file($workspace.'/.env.example') ? Dotenv::parse(File::get($workspace.'/.env.example')) : [];

        $values = [
            ...$example,
            'APP_ENV' => 'testing',
            'APP_DEBUG' => 'true',
            'APP_URL' => 'http://localhost',
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => ':memory:',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
            'BROADCAST_CONNECTION' => 'log',
            'ONLINE_TUNNEL_METRICS' => '',
        ];

        return collect($values)
            ->map(fn (?string $value, string $name): string => $name.'='.$this->envValue((string) $value))
            ->implode("\n")."\n";
    }

    protected function envValue(string $value): string
    {
        if (preg_match('/^[A-Za-z0-9_.:\/@+,=-]*$/', $value)) {
            return $value;
        }

        return str_contains($value, "'") ? '"'.addcslashes($value, '"\\$').'"' : "'{$value}'";
    }

    /**
     * The environment of a command in the copy. This process has the server's .env loaded; each
     * of those settings is removed, so the copy reads its own .env and never the live database.
     *
     * @param  array<string, string>  $overrides
     * @return array<string, string|false>
     */
    protected function environment(array $overrides = []): array
    {
        $serverSettings = is_file(base_path('.env')) ? array_keys(Dotenv::parse(File::get(base_path('.env')))) : [];

        return [
            ...array_fill_keys([...$serverSettings, ...self::SERVER_SETTINGS], false),
            // The copy lives inside this repository: git there must not find it and act on it.
            'GIT_CEILING_DIRECTORIES' => dirname($this->workspace()),
            'NO_COLOR' => '1',
            'FORCE_COLOR' => '0',
            ...$overrides,
        ];
    }

    protected function sameAsServer(string $workspace, string $file): bool
    {
        return is_file($workspace.'/'.$file) && is_file(base_path($file))
            && hash_file('sha256', $workspace.'/'.$file) === hash_file('sha256', base_path($file));
    }

    protected function mustPass(string $log, string $what, ProcessResult $result): void
    {
        File::append($log, "\$ {$what}\n".$result->output().$result->errorOutput());

        if (! $result->successful()) {
            $error = trim(preg_replace('/\e\[[0-9;?]*[A-Za-z]/', '', $result->errorOutput() ?: $result->output()) ?? '');

            throw new RuntimeException($what.' gagal: '.Str::limit($error, 200));
        }
    }

    /**
     * @param  list<string>  $arguments
     */
    protected function git(array $arguments, ?string $indexFile = null): string
    {
        $result = Process::path(base_path())
            ->env($indexFile !== null ? ['GIT_INDEX_FILE' => $indexFile] : [])
            ->timeout(120)
            ->run(['git', ...$arguments]);

        if (! $result->successful()) {
            throw new RuntimeException('git '.implode(' ', $arguments).' gagal: '.trim($result->errorOutput()));
        }

        return $result->output();
    }

    protected function headCommit(): ?string
    {
        $result = Process::path(base_path())->timeout(30)->run(['git', 'rev-parse', '--verify', 'HEAD']);

        return $result->successful() ? trim($result->output()) : null;
    }

    /**
     * @param  array<string, mixed>  $run
     */
    protected function save(array $run): void
    {
        $file = $this->path("runs/{$run['id']}.json");
        File::put($file.'.tmp', (string) json_encode($run, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        rename($file.'.tmp', $file);
    }

    /**
     * A run cut short (the computer restarted, the window was closed) is not left "running".
     */
    protected function markInterrupted(): void
    {
        foreach ($this->runs(5) as $run) {
            if ($run['status'] === 'running') {
                $this->save([...$run, 'status' => 'interrupted', 'finished_at' => $run['finished_at'] ?? now()->toIso8601String()]);
            }
        }
    }

    protected function prune(): void
    {
        $files = glob($this->path('runs/*.json')) ?: [];
        rsort($files);

        foreach (array_slice($files, max(1, (int) config('cicd.keep_runs'))) as $file) {
            File::delete([$file, substr($file, 0, -5).'.log']);
        }
    }

    /**
     * @return resource
     */
    protected function lock()
    {
        File::ensureDirectoryExists($this->path());
        $handle = fopen($this->path('ci.lock'), 'c');

        if ($handle === false) {
            throw new RuntimeException('Kunci CI di '.$this->path('ci.lock').' tidak bisa dibuat.');
        }

        $waited = 0;
        while (! flock($handle, LOCK_EX | LOCK_NB)) {
            if ($waited >= self::WAIT_SECONDS) {
                fclose($handle);

                throw new RuntimeException('CI lain masih berjalan lebih dari 30 menit. Lihat php artisan ci:status.');
            }
            sleep(2);
            $waited += 2;
        }

        return $handle;
    }
}
