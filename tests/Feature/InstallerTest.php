<?php

use App\Models\User;
use App\Services\Installer;
use App\Support\EnvironmentFile;
use App\Support\ServerSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->folder = storage_path('framework/testing/installer-'.bin2hex(random_bytes(4)));
    config(['server.installer' => true, 'server.settings_path' => $this->folder.'/server.json', 'server.lan_addresses' => '192.168.1.20', 'server.lan_port' => 2026]);
    $this->answers = fn (array $changes = []): array => [
        'kode' => app(Installer::class)->setupCode(),
        'school' => 'SMP Harapan',
        'name' => 'Bu Rina',
        'email' => 'rina@harapan.sch.id',
        'password' => 'kata-sandi-rina',
        'public_mode' => 'off',
        ...$changes,
    ];
});

afterEach(fn () => File::deleteDirectory($this->folder));

function tunnelToken(): string
{
    return base64_encode((string) json_encode(['a' => str_repeat('a', 32), 't' => '6ff42ae2-765d-4adf-8112-31c55c1551ef', 's' => base64_encode(str_repeat('s', 32))]));
}

test('a new server opens the installer whatever page is asked for', function () {
    $this->get('/')->assertRedirect(route('installer.show'));
    $this->get(route('login'))->assertRedirect(route('installer.show'));
    $this->getJson(route('login'))->assertStatus(503);
    $this->get('/up')->assertOk();
});

test('the installer asks for the code that is kept on the server', function () {
    $this->get(route('installer.show'))->assertOk()->assertSee('Kode pemasangan')->assertDontSee('Kata sandi');
    $this->get(route('installer.show', ['kode' => 'salah']))->assertForbidden()->assertSee('Kode tidak cocok');

    $code = trim(File::get($this->folder.'/kode-pemasangan.txt'));

    expect($code)->toHaveLength(12)
        ->and(substr(sprintf('%o', fileperms($this->folder.'/kode-pemasangan.txt')), -3))->toBe('600');

    $this->get(route('installer.show', ['kode' => strtoupper($code)]))
        ->assertOk()
        ->assertSee('Siapkan server ujian Anda')
        ->assertSee('http://192.168.1.20:2026')
        ->assertHeader('Referrer-Policy', 'no-referrer');
});

test('nobody becomes admin without the code', function (mixed $code) {
    $this->post(route('installer.store'), ($this->answers)(['kode' => $code]))->assertForbidden();

    expect(User::query()->count())->toBe(0);
})->with(['wrong' => ['aaaaaaaaaaaa'], 'empty' => [''], 'none' => [null], 'a list' => [['a']]]);

test('the installer makes the admin of the school and closes for good', function () {
    $this->post(route('installer.store'), ($this->answers)())
        ->assertOk()
        ->assertSee('Falcon Forms siap dipakai')
        ->assertSee('rina@harapan.sch.id')
        ->assertDontSee('kata-sandi-rina');

    $admin = User::query()->sole();

    expect($admin->isAdmin())->toBeTrue()
        ->and(Hash::check('kata-sandi-rina', $admin->password))->toBeTrue()
        ->and($admin->school_origin)->toBe('SMP Harapan')
        ->and($admin->quiz_preferences['default_school_name'])->toBe('SMP Harapan')
        ->and($admin->must_change_password)->toBeFalse()
        ->and(app(ServerSettings::class)->refresh()->installedAt())->not->toBeNull()
        ->and(File::exists($this->folder.'/kode-pemasangan.txt'))->toBeFalse();

    $this->get(route('installer.show'))->assertRedirect('/');
    $this->post(route('installer.store'), ($this->answers)(['email' => 'lain@harapan.sch.id']))->assertRedirect('/');
    expect(User::query()->count())->toBe(1);

    $this->post(route('login'), ['identifier' => 'rina@harapan.sch.id', 'password' => 'kata-sandi-rina']);
    $this->assertAuthenticatedAs($admin);
});

test('a server that already has accounts never opens the installer, also without its settings file', function () {
    User::factory()->create();

    $this->get(route('installer.show'))->assertRedirect('/');
    $this->get(route('login'))->assertOk();

    expect(app(ServerSettings::class)->refresh()->installedAt())->not->toBeNull();

    // Marked once, so later an emptied table does not open it either.
    User::query()->delete();
    $this->get(route('login'))->assertOk();
});

test('a server with accounts whose key is lost does not open the installer', function () {
    User::factory()->create();
    config(['app.key' => '']);

    expect(app(Installer::class)->isOpen())->toBeFalse();
});

test('a database that is down shows an error, not the installer', function () {
    config(['database.connections.pgsql.port' => 1]);
    DB::purge();

    expect(app(Installer::class)->isOpen())->toBeFalse();

    config(['app.key' => '']);
    expect(app(Installer::class)->isOpen())->toBeTrue();

    config(['database.connections.pgsql.port' => env('DB_PORT', 5432)]);
    DB::purge();
});

test('mistakes are shown on the form with what was filled in, except the password', function () {
    $this->post(route('installer.store'), ($this->answers)(['email' => 'bukan-email', 'password' => 'pendek', 'public_mode' => 'direct', 'public_domain' => '192.168.1.5']))
        ->assertUnprocessable()
        ->assertSee('Tulis email yang benar')
        ->assertSee('Kata sandi minimal 8 karakter.')
        ->assertSee('Isi nama domain, bukan alamat IP.')
        ->assertSee('SMP Harapan')
        ->assertDontSee('pendek');

    expect(User::query()->count())->toBe(0);
});

test('the domain and tunnel are taken from what is pasted', function () {
    $this->post(route('installer.store'), ($this->answers)([
        'public_mode' => 'cloudflare',
        'public_domain' => ' https://Ujian.Harapan.sch.id/login ',
        'tunnel_token' => 'sudo cloudflared service install '.tunnelToken(),
    ]))->assertOk()->assertSee('https://ujian.harapan.sch.id');

    $settings = app(ServerSettings::class)->refresh();

    expect($settings->publicMode())->toBe('cloudflare')
        ->and($settings->publicDomain())->toBe('ujian.harapan.sch.id')
        ->and($settings->tunnelToken())->toBe(tunnelToken())
        ->and(File::get($this->folder.'/server.json'))->not->toContain(tunnelToken());
});

test('the installer keeps database settings that work, and makes the database when it is not there', function () {
    $environment = $this->folder.'/env';
    File::ensureDirectoryExists($environment);
    File::put($environment.'/.env', "APP_NAME=\"Falcon Forms\"\nAPP_KEY=\n# Database\nDB_HOST=lama\nDB_PASSWORD=lama\n");
    app()->useEnvironmentPath($environment);
    config(['app.key' => '']);

    $connection = config('database.connections.pgsql');
    $name = 'alsenform_pasang_'.bin2hex(random_bytes(4));
    $database = ['host' => $connection['host'], 'port' => (int) $connection['port'], 'database' => $name, 'username' => $connection['username'], 'password' => (string) $connection['password']];

    try {
        app(Installer::class)->connectDatabase($database);
        $created = DB::selectOne('select count(*) as total from pg_database where datname = ?', [$name])->total;
    } finally {
        $server = new PDO("pgsql:host={$database['host']};port={$database['port']};dbname=postgres", $database['username'], $database['password']);
        $server->exec("drop database if exists \"{$name}\"");
    }

    $contents = File::get($environment.'/.env');

    expect($created)->toBe(1)
        ->and($contents)->toContain('APP_NAME="Falcon Forms"', '# Database', "DB_DATABASE={$name}", 'DB_CONNECTION=pgsql')
        ->and($contents)->toMatch('/^APP_KEY=base64:.{44}$/m')
        ->and($contents)->not->toContain('lama');
});

test('database settings that do not work are explained and not kept', function () {
    $environment = $this->folder.'/env';
    File::ensureDirectoryExists($environment);
    File::put($environment.'/.env', "DB_HOST=lama\n");
    app()->useEnvironmentPath($environment);

    expect(fn () => app(Installer::class)->connectDatabase(['host' => '127.0.0.1', 'port' => 1, 'database' => 'x', 'username' => 'x', 'password' => '']))
        ->toThrow(RuntimeException::class, 'PostgreSQL tidak menjawab di 127.0.0.1 port 1');

    expect(File::get($environment.'/.env'))->toBe("DB_HOST=lama\n");
});

test('a server with a working database cannot be pointed at another one', function () {
    $this->post(route('installer.database'), ['kode' => app(Installer::class)->setupCode(), 'host' => 'jahat.example.com', 'port' => 5432, 'database' => 'x', 'username' => 'x'])
        ->assertForbidden();
});

test('a password with special signs survives the .env file', function () {
    $environment = $this->folder.'/env';
    File::ensureDirectoryExists($environment);
    app()->useEnvironmentPath($environment);
    $password = 'a"b\\c$d #e\'f=g ${HOME}';

    app(EnvironmentFile::class)->set(['DB_PASSWORD' => $password]);

    expect(Dotenv\Dotenv::parse(File::get($environment.'/.env'))['DB_PASSWORD'])->toBe($password);
});

test('app:setup-link gives the link with the code until the server is installed', function () {
    $this->artisan('app:setup-link --only-url')
        ->expectsOutput('http://localhost:2026/pasang?kode='.app(Installer::class)->setupCode())
        ->assertSuccessful();

    User::factory()->create();
    $this->artisan('app:setup-link')->expectsOutputToContain('sudah dipasang')->assertSuccessful();
});

test('app:install does the same from the terminal', function () {
    $this->artisan('app:install --no-interaction --school="SMP Harapan"')->expectsOutputToContain('Email admin belum diisi')->assertFailed();

    $this->artisan('app:install --no-interaction --school="SMP Harapan" --name="Bu Rina" --email=Rina@harapan.sch.id')
        ->expectsOutputToContain('siap dipakai')
        ->assertSuccessful();

    expect(User::query()->sole()->email)->toBe('rina@harapan.sch.id');

    $this->artisan('app:install --no-interaction')->expectsOutputToContain('sudah dipasang')->assertFailed();
});
