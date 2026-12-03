<?php

use App\Console\Commands\CiHooksCommand;
use App\Services\LocalCi;
use App\Services\ServerHealth;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/*
 * CI lokal (php artisan ci:run): the checks of the old GitHub Actions, on this computer. The code
 * is copied to storage/ci/workspace and checked there, never in the folder the school's server
 * runs from. Every command is faked here: git, cp, composer, npm and the checks themselves.
 */

beforeEach(function () {
    $this->ciPath = storage_path('framework/testing/ci-'.Str::lower(Str::random(8)));
    $this->tree = str_repeat('a', 40);
    $this->head = str_repeat('c', 40);
    config(['cicd.path' => $this->ciPath, 'cicd.git_hooks' => $this->ciPath.'/git/hooks']);
    Process::preventStrayProcesses();
    fakeCi();
});

afterEach(function () {
    File::deleteDirectory($this->ciPath);
});

/**
 * Every command of a run passes, unless an override says otherwise.
 *
 * @param  array<string, mixed>  $overrides
 */
function fakeCi(array $overrides = []): void
{
    $test = test();

    Process::fake([
        "'git' 'rev-parse' '--git-path' 'index'" => Process::result($test->ciPath.'/no-index'),
        "'git' 'read-tree' 'HEAD'" => Process::result(),
        "'git' 'add' '--all'" => Process::result(),
        "'git' 'write-tree'" => fn () => Process::result($test->tree."\n"),
        "'git' 'rev-parse' '--verify' 'HEAD'" => Process::result($test->head."\n"),
        "'git' 'rev-parse' '--verify' 'HEAD^{commit}'" => Process::result($test->head."\n"),
        "'git' 'rev-parse' '{$test->head}^{tree}'" => Process::result(str_repeat('b', 40)."\n"),
        '*git archive*' => Process::result(),
        "'cp' '-cR'*" => Process::result(),
        "'composer'*" => Process::result('Generated autoload files'),
        "'npm' 'ci'*" => Process::result('added 400 packages'),
        '*vendor/bin/pint*' => Process::result('{"result":"pass"}'),
        "'npx' 'eslint'*" => Process::result(),
        "'npx' 'prettier'*" => Process::result('All matched files use Prettier code style!'),
        "*'npx' 'vite' 'build'" => Process::result('✓ built in 7.41s'),
        '*vendor/bin/pest*' => Process::result("  Tests:    3 skipped, 812 passed (9600 assertions)\n  Duration: 19.10s"),
        ...$overrides,
    ]);
}

test('ci:run checks the folder in a copy of its own, with a database of its own, and keeps the run', function () {
    $this->artisan('ci:run')
        ->expectsOutputToContain('mengetes isi folder ini')
        ->expectsOutputToContain('Tes otomatis (Pest)')
        ->expectsOutputToContain('CI LOLOS')
        ->assertSuccessful();

    $ci = app(LocalCi::class);
    $run = $ci->latest();

    expect($run)
        ->status->toBe('passed')
        ->tree->toBe($this->tree)
        ->commit->toBe($this->head)
        ->source->toBe('working')
        ->trigger->toBe('manual')
        ->and(collect($run['steps'])->pluck('status')->unique()->all())->toBe(['passed'])
        ->and(collect($run['steps'])->firstWhere('key', 'tests')['summary'])->toBe('3 dilewati, 812 lolos (9600 pemeriksaan)');

    // The copy reads a .env of its own: SQLite in memory, never the server's database.
    $environment = File::get($ci->workspace().'/.env');
    expect($environment)->toContain('APP_ENV=testing', 'DB_CONNECTION=sqlite', 'DB_DATABASE=:memory:', 'CACHE_STORE=array')
        ->and(File::get($ci->workspace().'/.ci-tree'))->toBe($this->tree);

    Process::assertRan(fn (PendingProcess $process): bool => is_string($process->command) && str_contains($process->command, "git archive --format=tar '{$this->tree}' | tar -x -C"));

    // The tests run in the copy, told to use SQLite, with every setting of the server taken away.
    Process::assertRan(function (PendingProcess $process) use ($ci): bool {
        return is_array($process->command)
            && in_array('vendor/bin/pest', $process->command, true)
            && $process->path === $ci->workspace()
            && $process->environment['DB_CONNECTION'] === 'sqlite'
            && $process->environment['DB_DATABASE'] === ':memory:'
            && $process->environment['APP_ENV'] === 'testing'
            && $process->environment['DB_PASSWORD'] === false
            && $process->environment['DB_HOST'] === false
            && $process->environment['GIT_CEILING_DIRECTORIES'] === dirname($ci->workspace());
    });
});

test('a failing check fails the run, the other checks still run, and it says where to look', function () {
    fakeCi(['*vendor/bin/pint*' => Process::result("  ⨯ app/Services/Contoh.php\n", exitCode: 1)]);

    $this->artisan('ci:run')
        ->expectsOutputToContain('CI GAGAL')
        ->assertFailed();

    $run = app(LocalCi::class)->latest();
    $steps = collect($run['steps'])->keyBy('key');

    expect($run['status'])->toBe('failed')
        ->and($steps['pint']['status'])->toBe('failed')
        ->and($steps['pint']['summary'])->toBe('1 file PHP belum rapi (jalankan vendor/bin/pint)')
        ->and($steps['tests']['status'])->toBe('passed')
        ->and(File::exists(app(LocalCi::class)->logPath($run['id'])))->toBeTrue();
});

test('the checks are skipped when the copy cannot be made', function () {
    fakeCi(['*git archive*' => Process::result(errorOutput: 'fatal: not a tree object', exitCode: 128)]);

    $this->artisan('ci:run')->assertFailed();

    $steps = collect(app(LocalCi::class)->latest()['steps'])->keyBy('key');

    expect($steps['prepare']['status'])->toBe('failed')
        ->and($steps['prepare']['summary'])->toContain('Mengambil kode dari git gagal: fatal: not a tree object')
        ->and($steps['tests']['status'])->toBe('skipped');
    Process::assertNotRan(fn (PendingProcess $process): bool => is_array($process->command) && in_array('vendor/bin/pest', $process->command, true));
});

test('code that passed is not checked again, unless asked', function () {
    $this->artisan('ci:run')->assertSuccessful();
    $this->artisan('ci:run --trigger=deploy')
        ->expectsOutputToContain('sudah lolos CI')
        ->assertSuccessful();

    $ranTests = fn (PendingProcess $process): bool => is_array($process->command) && in_array('vendor/bin/pest', $process->command, true);
    Process::assertRanTimes($ranTests, 1);

    $this->artisan('ci:run --again')->assertSuccessful();
    Process::assertRanTimes($ranTests, 2);
});

test('a commit is checked as git has it, not as the folder is', function () {
    $this->artisan('ci:run --commit=HEAD --trigger=commit')->assertSuccessful();

    expect(app(LocalCi::class)->latest())
        ->source->toBe('commit')
        ->tree->toBe(str_repeat('b', 40))
        ->trigger->toBe('commit');
    Process::assertRan(fn (PendingProcess $process): bool => is_string($process->command) && str_contains($process->command, "git archive --format=tar '".str_repeat('b', 40)."'"));
});

test('the copy reuses the packages of the server when the lock files match, and installs them when not', function () {
    $workspace = app(LocalCi::class)->workspace();
    fakeCi(['*git archive*' => function () use ($workspace) {
        File::copy(base_path('composer.lock'), $workspace.'/composer.lock');
        File::put($workspace.'/package-lock.json', '{"lockfileVersion": 3, "other": true}');

        return Process::result();
    }]);

    $this->artisan('ci:run')->assertSuccessful();

    Process::assertRan(fn (PendingProcess $process): bool => $process->command === ['composer', 'dump-autoload', '--no-interaction']);
    Process::assertNotRan(fn (PendingProcess $process): bool => is_array($process->command) && ($process->command[1] ?? null) === 'install');
    Process::assertRan(fn (PendingProcess $process): bool => is_array($process->command) && array_slice($process->command, 0, 2) === ['npm', 'ci']);
});

test('a run cut short is marked so, and old runs are removed', function () {
    config(['cicd.keep_runs' => 2]);
    File::ensureDirectoryExists($this->ciPath.'/runs');
    File::put($this->ciPath.'/runs/20261101-080000-abcd.json', json_encode(['id' => '20261101-080000-abcd', 'status' => 'running', 'tree' => 'x', 'commit' => null, 'source' => 'working', 'trigger' => 'manual', 'started_at' => now()->subDay()->toIso8601String(), 'finished_at' => null, 'seconds' => null, 'steps' => []]));

    $this->artisan('ci:run')->assertSuccessful();
    expect(app(LocalCi::class)->find('20261101-080000-abcd')['status'])->toBe('interrupted');

    $this->travel(1)->seconds();
    $this->artisan('ci:run --again')->assertSuccessful();

    expect(File::glob($this->ciPath.'/runs/*.json'))->toHaveCount(2)
        ->and(app(LocalCi::class)->find('20261101-080000-abcd'))->toBeNull();
});

test('ci:status tells whether the folder passed, the latest runs and the latest deploy', function () {
    $this->artisan('ci:status')
        ->expectsOutputToContain('belum lolos CI')
        ->expectsOutputToContain('Belum ada run CI')
        ->assertSuccessful();

    $this->artisan('ci:run')->assertSuccessful();

    $this->artisan('ci:status')
        ->expectsOutputToContain('Kode di folder ini lolos CI')
        ->expectsOutputToContain('Belum ada deploy')
        ->assertSuccessful();
});

test('ci:hooks makes git test every commit and stop a push that fails, and only touches its own hooks', function () {
    $hooks = config('cicd.git_hooks');
    File::ensureDirectoryExists(dirname($hooks));

    $this->artisan('ci:hooks')->expectsOutputToContain('Hook CI lokal terpasang')->assertSuccessful();

    $postCommit = File::get($hooks.'/post-commit');
    $prePush = File::get($hooks.'/pre-push');
    expect($postCommit)->toStartWith('#!/bin/sh')->toContain(CiHooksCommand::MARKER, 'ci:run --commit="$(git rev-parse HEAD)" --trigger=commit', 'nohup', '&')
        ->and($prePush)->toContain(CiHooksCommand::MARKER, 'ci:run --commit="$local_sha" --trigger=push', 'exit 1', 'Push dibatalkan')
        ->and(is_executable($hooks.'/post-commit') && is_executable($hooks.'/pre-push'))->toBeTrue();

    // Running it again rewrites its own hooks; another tool's hook is left alone.
    $this->artisan('ci:hooks')->assertSuccessful();
    File::put($hooks.'/pre-push', "#!/bin/sh\necho hook lain\n");
    $this->artisan('ci:hooks')->expectsOutputToContain('bukan buatan CI lokal')->assertFailed();
    expect(File::get($hooks.'/pre-push'))->toContain('hook lain');

    File::delete($hooks.'/pre-push');
    $this->artisan('ci:hooks --remove')->assertSuccessful();
    expect(File::exists($hooks.'/post-commit'))->toBeFalse();
});

test('Kesehatan Server tells whether the code of the folder passed the local CI', function () {
    Http::fake();
    $card = fn (): array => collect(app(ServerHealth::class)->checks())->firstWhere('key', 'cicd');

    expect($card())->toMatchArray(['value' => 'Belum pernah dijalankan', 'tone' => 'warn']);

    $this->artisan('ci:run')->assertSuccessful();
    cache()->forget('cicd:working-tree');

    expect($card())->toMatchArray(['value' => 'Kode sekarang lolos', 'tone' => 'good'])
        ->and($card()['detail'])->toContain('CI terakhir lolos');

    // The folder changed since: a tree that was not tested.
    $this->tree = str_repeat('d', 40);
    cache()->forget('cicd:working-tree');
    expect($card())->toMatchArray(['value' => 'Ada perubahan belum dites', 'tone' => 'warn']);
});
