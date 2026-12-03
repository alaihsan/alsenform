<?php

use App\Models\QuizForm;
use App\Services\LocalCi;
use App\Services\LocalCiWatch;
use App\Services\LocalDeploy;
use App\Services\ServerHealth;
use App\Support\PendingMigrations;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/*
 * CI/CD otomatis (php artisan ci:auto): a LaunchAgent runs php artisan ci:watch every minute.
 * Code that stopped changing for two minutes is checked once; a commit on main that passed goes
 * live by itself; nothing runs while students are working. Every command is faked here.
 */

beforeEach(function () {
    $this->root = storage_path('framework/testing/watch-'.Str::lower(Str::random(8)));
    $this->tree = str_repeat('a', 40);
    $this->head = str_repeat('c', 40);
    $this->headTree = str_repeat('f', 40);
    $this->branch = 'main';
    $this->served = 'NEW';
    $this->notifications = new ArrayObject;
    config([
        'cicd.path' => $this->root.'/ci',
        'cicd.public_build' => $this->root.'/public-build',
        'cicd.manifest_backups' => $this->root.'/backups',
        'cicd.launch_agents' => $this->root.'/LaunchAgents',
        'cicd.health_wait' => 0,
        'cicd.quiet_seconds' => 120,
        'cicd.auto_deploy' => true,
        'cicd.deploy_branch' => 'main',
        'cicd.notify' => true,
    ]);

    watchBundle($this->root.'/public-build', 'OLD');
    watchBundle($this->root.'/ci/release', 'NEW');

    $this->mock(PendingMigrations::class)->shouldReceive('names')->andReturn([]);
    Process::preventStrayProcesses();
    fakeWatch();
    Http::fake([
        '127.0.0.1:2026/up' => Http::response('ok'),
        '127.0.0.1:2026/login' => fn () => Http::response('<script src="/build/assets/app-'.$this->served.'.js"></script>'),
    ]);
});

afterEach(function () {
    File::deleteDirectory($this->root);
});

function watchBundle(string $directory, string $hash): void
{
    File::ensureDirectoryExists($directory.'/assets');
    File::put($directory."/assets/app-{$hash}.js", "console.log('{$hash}')");
    File::put($directory.'/manifest.json', json_encode([LocalDeploy::ENTRY => ['file' => "assets/app-{$hash}.js", 'isEntry' => true]]));
}

/**
 * @param  array<string, mixed>  $overrides
 */
function fakeWatch(array $overrides = []): void
{
    $test = test();

    Process::fake([
        "'git' 'rev-parse' '--git-path' 'index'" => Process::result($test->root.'/no-index'),
        "'git' 'read-tree' 'HEAD'" => Process::result(),
        "'git' 'add' '--all'" => Process::result(),
        "'git' 'write-tree'" => fn () => Process::result($test->tree."\n"),
        "'git' 'rev-parse' '--verify' 'HEAD'" => fn () => Process::result($test->head."\n"),
        "'git' 'rev-parse' '--verify' 'HEAD^{commit}'" => fn () => Process::result($test->head."\n"),
        "'git' 'rev-parse' '*^{tree}'" => fn () => Process::result($test->headTree."\n"),
        "'git' 'rev-parse' '--abbrev-ref' 'HEAD'" => fn () => Process::result($test->branch."\n"),
        '*git archive*' => Process::result(),
        "'cp' '-cR'*" => Process::result(),
        "'composer'*" => Process::result(),
        "'npm' 'ci'*" => Process::result(),
        "*'vendor/bin/pint' '--test'" => Process::result(),
        "'npx' 'eslint'*" => Process::result(),
        "'npx' 'prettier'*" => Process::result(),
        "*'npx' 'vite' 'build'" => Process::result('✓ built in 7s'),
        '*vendor/bin/pest*' => Process::result('  Tests:    820 passed (9793 assertions)'),
        "*'npx' 'vite' 'build' '--outDir'*" => Process::result('✓ built in 7s'),
        "'osascript'*" => function (PendingProcess $process) use ($test) {
            $test->notifications->append($process->command[2]);

            return Process::result();
        },
        "'launchctl'*" => Process::result(),
        ...$overrides,
    ]);
}

/**
 * The checks of the CI ran this many times.
 */
function testsRan(int $times): void
{
    Process::assertRanTimes(fn (PendingProcess $process): bool => is_array($process->command) && in_array('vendor/bin/pest', $process->command, true), $times);
}

function deploysBuilt(int $times): void
{
    Process::assertRanTimes(fn (PendingProcess $process): bool => is_array($process->command) && in_array('--outDir', $process->command, true), $times);
}

test('changed code is checked once it stopped changing for two minutes, and only once', function () {
    $this->artisan('ci:watch')->expectsOutputToContain('Kode berubah: CI berjalan setelah kode tidak berubah 2 menit.')->assertSuccessful();
    $this->travel(61)->seconds();
    $this->artisan('ci:watch')->assertSuccessful();
    testsRan(0);

    $this->travel(60)->seconds();
    $this->artisan('ci:watch')
        ->expectsOutputToContain('Ada perubahan yang belum di-commit: dipasang otomatis setelah di-commit.')
        ->assertSuccessful();
    testsRan(1);
    expect(app(LocalCi::class)->latest())->trigger->toBe('auto')->status->toBe('passed');

    $this->travel(60)->seconds();
    $this->artisan('ci:watch')->doesntExpectOutputToContain('Kode berubah')->assertSuccessful();
    testsRan(1);
    deploysBuilt(0);
});

test('a change while waiting starts the wait again', function () {
    $this->artisan('ci:watch')->assertSuccessful();
    $this->travel(100)->seconds();
    $this->tree = str_repeat('b', 40);
    $this->artisan('ci:watch')->assertSuccessful();
    $this->travel(100)->seconds();
    $this->artisan('ci:watch')->assertSuccessful();

    testsRan(0);
});

test('a failure is told by a notification once, and the same code is not checked again', function () {
    fakeWatch(["*'vendor/bin/pint' '--test'" => Process::result("  ⨯ app/Contoh.php\n", exitCode: 1)]);

    $this->artisan('ci:watch');
    $this->travel(121)->seconds();
    $this->artisan('ci:watch')->expectsOutputToContain('CI gagal untuk kode ini')->assertSuccessful();
    $this->travel(60)->seconds();
    $this->artisan('ci:watch')->assertSuccessful();

    testsRan(1);
    expect($this->notifications)->toHaveCount(1)
        ->and($this->notifications[0])->toContain('Falcon Forms · CI gagal', 'Gaya kode PHP (Pint)');
});

test('nothing is checked while students are working on an exam', function () {
    $session = startedAttempt(QuizForm::factory()->create(), null, ['last_seen_at' => now()]);

    $this->artisan('ci:watch');
    $this->travel(121)->seconds();
    $session->forceFill(['last_seen_at' => now()])->save();
    $this->artisan('ci:watch')->expectsOutputToContain('1 siswa sedang mengerjakan ujian: CI menunggu ujian selesai.')->assertSuccessful();
    testsRan(0);

    // The exam is over: the page stopped being in touch.
    $this->travel(5)->minutes();
    $this->artisan('ci:watch')->assertSuccessful();
    testsRan(1);
});

test('a commit on main that passed goes live by itself, once, with a notification', function () {
    $this->headTree = $this->tree;

    $this->artisan('ci:watch');
    $this->travel(121)->seconds();
    $this->artisan('ci:watch')->expectsOutputToContain('Commit cccccc')->assertSuccessful();

    expect(File::get($this->root.'/public-build/manifest.json'))->toContain('app-NEW.js')
        ->and(app(LocalDeploy::class)->latest())->trigger->toBe('auto')->status->toBe('passed')->tree->toBe($this->tree)
        ->and($this->notifications)->toHaveCount(1)
        ->and($this->notifications[0])->toContain('Terpasang otomatis', 'Commit ccccccc lolos CI');

    $this->travel(60)->seconds();
    $this->artisan('ci:watch')->assertSuccessful();
    deploysBuilt(1);
});

test('a passed commit waits for the exam to end before it goes live', function () {
    $this->headTree = $this->tree;
    $this->artisan('ci:watch');
    $this->travel(121)->seconds();
    // The code passed already (by its commit, say); now a student starts working.
    app(LocalCi::class)->run(app(LocalCi::class)->workingCopy());
    $session = startedAttempt(QuizForm::factory()->create(), null, ['last_seen_at' => now()]);

    $this->artisan('ci:watch')
        ->expectsOutputToContain('Commit lolos CI. 1 siswa sedang mengerjakan ujian: dipasang setelah ujian selesai.')
        ->assertSuccessful();
    deploysBuilt(0);

    $session->forceFill(['submitted_at' => now()])->save();
    $this->artisan('ci:watch')->assertSuccessful();
    deploysBuilt(1);
});

test('code that is not committed, or not on main, never goes live by itself', function () {
    $this->artisan('ci:watch');
    $this->travel(121)->seconds();
    $this->artisan('ci:watch')->expectsOutputToContain('belum di-commit')->assertSuccessful();

    $this->headTree = $this->tree;
    $this->branch = 'fitur-baru';
    $this->travel(60)->seconds();
    $this->artisan('ci:watch')->expectsOutputToContain('Hanya commit di branch main yang dipasang otomatis (sekarang fitur-baru).')->assertSuccessful();

    deploysBuilt(0);
});

test('a failed automatic deploy is told once and not tried again every minute', function () {
    $this->headTree = $this->tree;
    $this->served = 'OLD';

    $this->artisan('ci:watch');
    $this->travel(121)->seconds();
    $this->artisan('ci:watch')->expectsOutputToContain('Deploy otomatis commit ccccccc gagal')->assertSuccessful();
    $this->travel(60)->seconds();
    $this->artisan('ci:watch')->assertSuccessful();

    deploysBuilt(1);
    expect(File::get($this->root.'/public-build/manifest.json'))->toContain('app-OLD.js')
        ->and(collect($this->notifications)->filter(fn (string $script): bool => str_contains($script, 'Deploy otomatis gagal')))->toHaveCount(1);
});

test('ci:auto installs the LaunchAgent and starts it, and --off removes it', function () {
    $watch = app(LocalCiWatch::class);

    $this->artisan('ci:auto')->expectsOutputToContain('CI/CD otomatis menyala')->assertSuccessful();

    $plist = File::get($watch->plistPath());
    expect($plist)->toContain('<string>com.alsenform.ci</string>', '<string>ci:watch</string>', '<key>StartInterval</key>', '<integer>60</integer>', '<key>Nice</key>', htmlspecialchars(PHP_BINARY, ENT_XML1))
        ->and(simplexml_load_string($plist))->not->toBeFalse();
    Process::assertRan(fn (PendingProcess $process): bool => $process->command === ['launchctl', 'bootstrap', 'gui/'.posix_getuid(), $watch->plistPath()]);

    Http::fake();
    $this->artisan('ci:status')->expectsOutputToContain('Otomatis: menyala')->assertSuccessful();
    expect(collect(app(ServerHealth::class)->checks())->firstWhere('key', 'cicd')['detail'])->toContain('otomatis menyala');

    $this->artisan('ci:auto --off')->expectsOutputToContain('dimatikan')->assertSuccessful();
    expect(File::exists($watch->plistPath()))->toBeFalse();
    Process::assertRan(fn (PendingProcess $process): bool => $process->command === ['launchctl', 'bootout', 'gui/'.posix_getuid().'/com.alsenform.ci']);
    $this->artisan('ci:status')->expectsOutputToContain('Otomatis: mati')->assertSuccessful();
});
