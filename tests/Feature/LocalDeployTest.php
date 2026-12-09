<?php

use App\Models\QuizForm;
use App\Services\LocalDeploy;
use App\Support\PendingMigrations;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/*
 * CD lokal (php artisan deploy): code that passed the local CI goes live. The new bundle is built
 * beside the one the server gives and swapped in by its manifest, the old files kept, so the exam
 * pages already open keep working. Here public/build is a folder of the test, and every command is
 * faked: git, the build, artisan and launchctl.
 */

beforeEach(function () {
    $this->root = storage_path('framework/testing/deploy-'.Str::lower(Str::random(8)));
    $this->tree = str_repeat('a', 40);
    config([
        'cicd.path' => $this->root.'/ci',
        'cicd.public_build' => $this->root.'/public-build',
        'cicd.manifest_backups' => $this->root.'/backups',
        'cicd.health_wait' => 0,
        'cicd.restart_wait' => 0,
    ]);

    // The server gives the old bundle; the build makes the new one in storage/ci/release.
    writeBundle($this->root.'/public-build', 'OLD', withBrotli: true);
    writeBundle($this->root.'/ci/release', 'NEW');

    // The code of the folder passed the CI already.
    File::ensureDirectoryExists($this->root.'/ci/runs');
    File::put($this->root.'/ci/runs/20261128-090000-pass.json', json_encode([
        'id' => '20261128-090000-pass', 'tree' => $this->tree, 'commit' => str_repeat('c', 40), 'source' => 'working', 'trigger' => 'manual',
        'status' => 'passed', 'started_at' => now()->toIso8601String(), 'finished_at' => now()->toIso8601String(), 'seconds' => 60, 'steps' => [],
    ]));

    $this->pending = [];
    $this->mock(PendingMigrations::class)->shouldReceive('names')->andReturnUsing(fn () => $this->pending);

    Process::preventStrayProcesses();
    fakeDeploy();
    // The server, asked after the deploy, answers with the pages of this bundle.
    $this->servedBundle = 'NEW';
    Http::fake([
        '127.0.0.1:2026/up' => Http::response('ok'),
        '127.0.0.1:2026/login' => fn () => Http::response('<script type="module" src="http://127.0.0.1:2026/build/assets/app-'.$this->servedBundle.'.js"></script>'),
    ]);
});

afterEach(function () {
    File::deleteDirectory($this->root);
});

/**
 * A bundle as Vite writes it: a manifest naming its entry, and the entry itself.
 */
function writeBundle(string $directory, string $hash, bool $withBrotli = false, ?string $manifestNames = null): void
{
    File::ensureDirectoryExists($directory.'/assets');
    File::put($directory."/assets/app-{$hash}.js", "console.log('{$hash}')");
    $manifest = json_encode([LocalDeploy::ENTRY => ['file' => $manifestNames ?? "assets/app-{$hash}.js", 'isEntry' => true]]);
    File::put($directory.'/manifest.json', $manifest);
    File::put($directory.'/manifest.json.gz', gzencode($manifest));
    if ($withBrotli) {
        File::put($directory.'/manifest.json.br', 'br:'.$manifest);
    }
}

/**
 * @param  array<string, mixed>  $overrides
 */
function fakeDeploy(array $overrides = []): void
{
    $test = test();

    Process::fake([
        "'git' 'rev-parse' '--git-path' 'index'" => Process::result($test->root.'/no-index'),
        "'git' 'read-tree' 'HEAD'" => Process::result(),
        "'git' 'add' '--all'" => Process::result(),
        "'git' 'write-tree'" => fn () => Process::result($test->tree."\n"),
        "'git' 'rev-parse' '--verify' 'HEAD'" => Process::result(str_repeat('c', 40)."\n"),
        "*'npx' 'vite' 'build' '--outDir'*" => Process::result('✓ built in 7s'),
        "*'artisan' 'db:backup' '--no-interaction'" => Process::result('Backup database tersimpan'),
        "*'artisan' 'migrate' '--force' '--no-interaction'" => Process::result('Migrated'),
        "'launchctl' 'kickstart' '-k'*" => Process::result(),
        "*'artisan' 'route:cache' '--no-interaction'" => Process::result('Routes cached'),
        "*'artisan' 'config:cache' '--no-interaction'" => Process::result('Configuration cached'),
        ...$overrides,
    ]);
}

function servedManifest(): string
{
    return File::get(test()->root.'/public-build/manifest.json');
}

test('deploy adds the new pages beside the old ones and swaps the manifest, keeping the old one', function () {
    $this->artisan('deploy')
        ->expectsOutputToContain('Sudah lolos sebelumnya')
        ->expectsOutputToContain('Server menjawab dengan tampilan baru')
        ->expectsOutputToContain('Terpasang')
        ->assertSuccessful();

    $build = $this->root.'/public-build';
    expect(servedManifest())->toContain('app-NEW.js')
        ->and(File::exists($build.'/assets/app-NEW.js'))->toBeTrue()
        // Exam pages opened before the deploy still load their own files.
        ->and(File::exists($build.'/assets/app-OLD.js'))->toBeTrue()
        ->and(gzdecode(File::get($build.'/manifest.json.gz')))->toContain('app-NEW.js')
        // The new build has no Brotli copy: the old one must not be sent instead.
        ->and(File::exists($build.'/manifest.json.br'))->toBeFalse();

    $deploy = app(LocalDeploy::class)->latest();
    expect($deploy['status'])->toBe('passed')
        ->and($deploy['ci_run'])->toBe('20261128-090000-pass')
        ->and(File::get($deploy['backup'].'/manifest.json'))->toContain('app-OLD.js')
        ->and(File::exists($deploy['backup'].'/manifest.json.br'))->toBeTrue();

    Process::assertNotRan(fn (PendingProcess $process): bool => is_array($process->command) && in_array('migrate', $process->command, true));
    Process::assertNotRan(fn (PendingProcess $process): bool => is_array($process->command) && $process->command[0] === 'launchctl');
});

test('code that has not passed is checked first, and a failing CI changes nothing on the server', function () {
    $this->tree = str_repeat('e', 40);
    fakeDeploy([
        '*git archive*' => Process::result(),
        "'cp' '-cR'*" => Process::result(),
        "'composer'*" => Process::result(),
        "'npm' 'ci'*" => Process::result(),
        '*vendor/bin/pint*' => Process::result("  ⨯ app/Contoh.php\n", exitCode: 1),
        "'npx' 'eslint'*" => Process::result(),
        "'npx' 'prettier'*" => Process::result(),
        "*'npx' 'vite' 'build'" => Process::result(),
        '*vendor/bin/pest*' => Process::result('Tests: 800 passed'),
    ]);

    $this->artisan('deploy')
        ->expectsOutputToContain('CI gagal di Gaya kode PHP (Pint)')
        ->expectsOutputToContain('Deploy berhenti')
        ->assertFailed();

    expect(servedManifest())->toContain('app-OLD.js')
        ->and(File::exists($this->root.'/public-build/assets/app-NEW.js'))->toBeFalse();
    Process::assertNotRan(fn (PendingProcess $process): bool => is_array($process->command) && in_array('--outDir', $process->command, true));
});

test('a database change waits while students are working unless forced, and is backed up first', function () {
    $this->pending = ['2026_11_28_000000_add_something'];
    $order = [];
    fakeDeploy([
        "*'artisan' 'db:backup' '--no-interaction'" => function () use (&$order) {
            $order[] = 'db:backup';

            return Process::result('Backup database tersimpan');
        },
        "*'artisan' 'migrate' '--force' '--no-interaction'" => function () use (&$order) {
            $order[] = 'migrate';

            return Process::result('Migrated');
        },
    ]);
    startedAttempt(QuizForm::factory()->create(), null, ['last_seen_at' => now()]);

    $this->artisan('deploy')
        ->expectsOutputToContain('1 siswa sedang mengerjakan ujian, dan deploy ini mengubah struktur database')
        ->assertFailed();
    expect(servedManifest())->toContain('app-OLD.js');
    expect($order)->toBe([]);

    $this->artisan('deploy --force')
        ->expectsOutputToContain('1 pembaruan dijalankan (database di-backup dulu)')
        ->assertSuccessful();

    expect($order)->toBe(['db:backup', 'migrate'])
        ->and(servedManifest())->toContain('app-NEW.js');
});

test('a new bundle goes live while students are working: their open pages keep their files', function () {
    startedAttempt(QuizForm::factory()->create(), null, ['last_seen_at' => now()]);

    $this->artisan('deploy')
        ->expectsOutputToContain('1 siswa mengerjakan: halaman yang terbuka tetap berjalan')
        ->assertSuccessful();

    expect(servedManifest())->toContain('app-NEW.js');
});

test('a server that does not answer with the new pages gets the old manifest back', function () {
    $this->servedBundle = 'OLD';

    $this->artisan('deploy')
        ->expectsOutputToContain('Halaman masuk belum memuat tampilan baru')
        ->assertFailed();

    $deploy = app(LocalDeploy::class)->latest();
    expect(servedManifest())->toContain('app-OLD.js')
        ->and(File::exists($this->root.'/public-build/manifest.json.br'))->toBeTrue()
        ->and($deploy['status'])->toBe('failed')
        ->and(collect($deploy['steps'])->firstWhere('key', 'health')['summary'])->toEndWith('Manifest lama sudah dikembalikan.');
});

test('a manifest naming a file that is not there is never put in place', function () {
    writeBundle($this->root.'/ci/release', 'NEW', manifestNames: 'assets/app-MISSING.js');

    $this->artisan('deploy')
        ->expectsOutputToContain('1 file tampilan tidak ada di public/build, misalnya assets/app-MISSING.js')
        ->assertFailed();

    expect(servedManifest())->toContain('app-OLD.js');
});

test('a file of the new bundle never replaces one of the same name with other content', function () {
    File::put($this->root.'/public-build/assets/app-NEW.js', 'something else');

    $this->artisan('deploy')
        ->expectsOutputToContain('File app-NEW.js sudah ada dengan isi lain; tidak ditimpa.')
        ->assertFailed();

    expect(File::get($this->root.'/public-build/assets/app-NEW.js'))->toBe('something else')
        ->and(servedManifest())->toContain('app-OLD.js');
});

test('--restart runs lan:serve again through its LaunchAgent', function () {
    $this->artisan('deploy --restart')->assertSuccessful();

    Process::assertRan(fn (PendingProcess $process): bool => $process->command === ['launchctl', 'kickstart', '-k', 'gui/'.posix_getuid().'/com.alsenform.lan']);
});

test('deploy:rollback puts the manifest of before the last deploy back', function () {
    $this->artisan('deploy')->assertSuccessful();
    $backup = basename(app(LocalDeploy::class)->latest()['backup']);

    $this->artisan('deploy:rollback')
        ->expectsConfirmation("Kembalikan tampilan ke {$backup}?", 'yes')
        ->expectsOutputToContain("Tampilan dikembalikan ke {$backup}")
        ->assertSuccessful();

    expect(servedManifest())->toContain('app-OLD.js')
        ->and(File::exists($this->root.'/public-build/manifest.json.br'))->toBeTrue();

    $this->artisan('deploy:rollback build-manifest-19990101-000000')
        ->expectsConfirmation('Kembalikan tampilan ke build-manifest-19990101-000000?', 'yes')
        ->expectsOutputToContain('tidak ditemukan')
        ->assertFailed();
});
