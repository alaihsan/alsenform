<?php

use App\Models\User;
use App\Services\CloudflareTunnel;
use App\Services\ServerAddress;
use App\Support\PublicDns;
use App\Support\ServerProof;
use App\Support\ServerSettings;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->folder = storage_path('framework/testing/address-'.bin2hex(random_bytes(4)));
    config(['server.settings_path' => $this->folder.'/server.json', 'server.lan_addresses' => '192.168.1.20, 127.0.0.1, bukan-ip', 'server.lan_port' => 80, 'app.lan_host' => '']);
    $this->admin = User::factory()->create(['role' => 'admin', 'is_admin' => true]);
    $this->token = base64_encode((string) json_encode(['a' => str_repeat('a', 32), 't' => '6ff42ae2-765d-4adf-8112-31c55c1551ef', 's' => base64_encode(str_repeat('s', 32))]));
    $this->useDomain = fn (string $mode) => app(ServerSettings::class)->savePublicAddress($mode, 'ujian.harapan.sch.id', $mode === 'cloudflare' ? $this->token : null);
    $this->dns = function (array $addresses, ?string $publicAddress = '203.0.113.7'): void {
        $this->mock(PublicDns::class, fn ($mock) => $mock->shouldReceive('addresses')->andReturn($addresses)->getMock()->shouldReceive('publicAddress')->andReturn($publicAddress));
    };
    $this->checks = fn () => collect($this->actingAs($this->admin)->postJson(route('server-address.check'))->assertOk()->json('checks'))->keyBy('key');
    $this->answerAsThisServer = fn () => Http::fake(['ujian.harapan.sch.id/*' => fn (ClientRequest $request) => Http::response(ServerProof::sign(basename((string) parse_url($request->url(), PHP_URL_PATH))))]);
});

afterEach(fn () => File::deleteDirectory($this->folder));

test('only admins open and change the server address', function (string $role) {
    $this->actingAs(User::factory()->create(['role' => $role, 'nis' => $role === 'siswa' ? '90010001' : null]));

    $this->get(route('server-address.edit'))->assertForbidden();
    $this->put(route('server-address.update'), ['public_mode' => 'off'])->assertForbidden();
    $this->post(route('server-address.check'))->assertForbidden();
})->with(['guru', 'siswa']);

test('the page shows the local addresses and never the tunnel token', function () {
    ($this->useDomain)('cloudflare');

    $response = $this->actingAs($this->admin)->get(route('server-address.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/ServerAddress')
            ->where('lanUrls', ['http://192.168.1.20'])
            ->where('publicUrl', 'https://ujian.harapan.sch.id')
            ->where('hasTunnelToken', true));

    expect($response->getContent())->not->toContain($this->token);
});

test('the package shows the address that works, never the one Docker uses', function () {
    $this->actingAs($this->admin);
    $shown = fn (string $openedOn): array => $this->get("http://{$openedOn}/settings/server-address")->assertOk()->inertiaProps('lanUrls');
    config(['server.is_package' => true]);

    expect($shown('localhost'))->toBe(['http://192.168.1.20'])
        ->and($shown('192.168.1.20'))->toBe(['http://192.168.1.20'])
        // The router gave the server another address after it was installed.
        ->and($shown('192.168.1.77'))->toBe(['http://192.168.1.77'])
        // Not an address on the school network.
        ->and($shown('203.0.113.9'))->toBe(['http://192.168.1.20'])
        ->and($shown('127.0.0.1'))->toBe(['http://192.168.1.20']);

    // Never enough to write it in an email: the visitor writes the Host header.
    expect(app(ServerAddress::class)->isOwnHost('192.168.1.77'))->toBeFalse();

    config(['server.lan_addresses' => '']);
    expect($shown('localhost'))->toBe([]);
});

test('an admin sets the domain, and turning it off keeps it for later', function () {
    $this->actingAs($this->admin)->put(route('server-address.update'), ['public_mode' => 'direct', 'public_domain' => 'https://Ujian.Harapan.sch.id:443/'])->assertSessionHasNoErrors();
    expect(app(ServerSettings::class)->refresh()->publicDomain())->toBe('ujian.harapan.sch.id');

    $this->put(route('server-address.update'), ['public_mode' => 'off', 'public_domain' => ''])->assertSessionHasNoErrors();
    $settings = app(ServerSettings::class)->refresh();
    expect($settings->publicDomain())->toBeNull()
        ->and($settings->savedDomain())->toBe('ujian.harapan.sch.id');
});

test('an address that cannot work is refused with the reason', function (array $input, string $field, string $message) {
    $this->actingAs($this->admin)->put(route('server-address.update'), $input)->assertSessionHasErrors([$field => $message]);
})->with([
    'no domain' => [['public_mode' => 'direct'], 'public_domain', 'Isi domain yang dipakai, misalnya ujian.sekolah.sch.id.'],
    'IP address' => [['public_mode' => 'direct', 'public_domain' => '203.0.113.7'], 'public_domain', 'Isi nama domain, bukan alamat IP. Alamat IP lokal selalu terbuka tanpa diatur di sini.'],
    'local name' => [['public_mode' => 'direct', 'public_domain' => 'falcon.intranet'], 'public_domain', 'Nama ini hanya berlaku di jaringan lokal. Pakai domain yang terdaftar di internet, misalnya ujian.sekolah.sch.id.'],
    'not a domain' => [['public_mode' => 'direct', 'public_domain' => 'ujian sekolah'], 'public_domain', 'Tulis domain lengkap, misalnya ujian.sekolah.sch.id.'],
    'no token' => [['public_mode' => 'cloudflare', 'public_domain' => 'ujian.harapan.sch.id'], 'tunnel_token', 'Tempel token tunnel dari Cloudflare.'],
    'wrong token' => [['public_mode' => 'cloudflare', 'public_domain' => 'ujian.harapan.sch.id', 'tunnel_token' => 'halo'], 'tunnel_token', 'Token ini tidak dikenali. Salin seluruh perintah atau token dari halaman tunnel di Cloudflare.'],
]);

test('a package whose ports are taken does not offer the direct domain', function () {
    config(['server.is_package' => true, 'server.has_public_ports' => false]);

    $this->actingAs($this->admin)->put(route('server-address.update'), ['public_mode' => 'direct', 'public_domain' => 'ujian.harapan.sch.id'])->assertSessionHasErrors('public_mode');
});

test('a certificate is only allowed for the domain that leads straight here', function () {
    $this->get('/alamat-server/izin-sertifikat?domain=ujian.harapan.sch.id')->assertNotFound();

    ($this->useDomain)('direct');
    $this->get('/alamat-server/izin-sertifikat?domain=ujian.harapan.sch.id')->assertOk();
    $this->get('/alamat-server/izin-sertifikat?domain=orang-lain.com')->assertNotFound();
    $this->get('/alamat-server/izin-sertifikat')->assertNotFound();

    ($this->useDomain)('cloudflare');
    $this->get('/alamat-server/izin-sertifikat?domain=ujian.harapan.sch.id')->assertNotFound();
});

test('the domain is opened over HTTPS, the school network stays on http', function () {
    ($this->useDomain)('direct');

    $this->get('http://ujian.harapan.sch.id/login?a=1')->assertRedirect('https://ujian.harapan.sch.id/login?a=1');
    $this->get('https://ujian.harapan.sch.id/login')->assertOk();
    $this->get('http://192.168.1.20/login')->assertOk();
    // Through a tunnel on another computer: already HTTPS for the visitor, so not sent round again.
    $this->get('http://ujian.harapan.sch.id/login', ['X-Forwarded-Proto' => 'https'])->assertOk();
});

test('the check proves that the domain opens this very server', function () {
    ($this->useDomain)('direct');
    ($this->dns)(['203.0.113.7']);
    ($this->answerAsThisServer)();

    expect(($this->checks)()->map->tone->all())->toBe(['domain' => 'good', 'page' => 'good']);
});

test('the check says what is wrong with the domain', function (array $addresses, Closure $fake, array $tones, string $hint) {
    ($this->useDomain)('direct');
    ($this->dns)($addresses);
    $fake();

    $checks = ($this->checks)();

    expect($checks->map->tone->all())->toBe($tones)
        ->and($checks->last()['hint'])->toContain($hint);
})->with([
    'no DNS record' => [[], fn () => Http::preventStrayRequests(), ['domain' => 'bad'], '203.0.113.7'],
    'another server answers' => [['198.51.100.9'], fn () => Http::fake(['*' => Http::response('<html>Situs lain</html>')]), ['domain' => 'warn', 'page' => 'bad'], 'server atau situs lain'],
    'ports closed' => [['203.0.113.7'], fn () => Http::fake(['*' => Http::failedConnection('cURL error 28: Connection timed out')]), ['domain' => 'good', 'page' => 'bad'], 'port 80 dan 443'],
    'no certificate' => [['203.0.113.7'], fn () => Http::fake(['*' => Http::failedConnection('cURL error 60: SSL certificate problem')]), ['domain' => 'good', 'page' => 'bad'], 'Caddy'],
]);

test('a router that cannot open its own address is no problem when the certificate is there', function () {
    ($this->useDomain)('direct');
    ($this->dns)(['203.0.113.7']);
    $attempts = 0;
    Http::fake(function (ClientRequest $request) use (&$attempts) {
        return ++$attempts === 1
            ? Http::failedConnection('cURL error 28: Connection timed out')($request)
            : Http::response(ServerProof::sign(basename((string) parse_url($request->url(), PHP_URL_PATH))));
    });

    $page = ($this->checks)()->get('page');

    expect($page['tone'])->toBe('good')->and($page['hint'])->toContain('pakai alamat lokal');
});

test('the state of the Cloudflare Tunnel is part of the check', function (?string $state, string $tone) {
    ($this->useDomain)('cloudflare');
    ($this->dns)(['104.16.1.1']);
    ($this->answerAsThisServer)();
    if ($state !== null) {
        app(CloudflareTunnel::class)->record($state);
    }

    expect(($this->checks)()->get('tunnel')['tone'])->toBe($tone);

    $this->travel(2)->minutes();
    expect(($this->checks)()->get('tunnel')['tone'])->toBe('bad');
})->with([[CloudflareTunnel::CONNECTED, 'good'], [CloudflareTunnel::CONNECTING, 'warn'], [CloudflareTunnel::STANDBY, 'warn'], [CloudflareTunnel::MISSING_PROGRAM, 'bad'], [null, 'bad']]);

test('tunnel:run starts cloudflared with the token out of sight, only when it is wanted', function () {
    config(['server.cloudflared' => '/bin/true']);
    Process::fake();
    Http::fake(['127.0.0.1:20242/ready' => Http::response(['readyConnections' => 4])]);

    $this->artisan('tunnel:run --once')->assertSuccessful();
    Process::assertNothingRan();

    ($this->useDomain)('cloudflare');
    $this->artisan('tunnel:run --once')->assertSuccessful();
    Process::assertRan(fn ($process): bool => $process->environment === ['TUNNEL_TOKEN' => $this->token] && ! str_contains(implode(' ', $process->command), $this->token));

    // A tunnel:run that ended leaves no state behind.
    expect(app(CloudflareTunnel::class)->status()['state'])->toBe(CloudflareTunnel::OFF);
});

test('the domain shows in the top bar and in the Caddy site', function () {
    ($this->useDomain)('direct');

    $this->actingAs($this->admin)->getJson(route('online-address'))->assertExactJson(['configured' => true, 'url' => 'https://ujian.harapan.sch.id', 'isPermanent' => true]);

    // Through a tunnel it is only open while the tunnel is connected.
    ($this->useDomain)('cloudflare');
    $this->getJson(route('online-address'))->assertExactJson(['configured' => true, 'url' => null, 'isPermanent' => true]);
    app(CloudflareTunnel::class)->record(CloudflareTunnel::CONNECTED);
    $this->getJson(route('online-address'))->assertJsonPath('url', 'https://ujian.harapan.sch.id');

    ($this->useDomain)('direct');
    config(['app.lan_host' => 'falcon.intranet']);
    $this->artisan('lan:caddy')->expectsOutputToContain('ujian.harapan.sch.id {')->assertSuccessful();
});
