<?php

use App\Models\AnswerFile;
use App\Models\QuizForm;
use App\Models\ServerError;
use App\Models\User;
use App\Services\AudioCompressor;
use App\Services\ImageOptimizationService;
use App\Support\ServerErrorRecorder;
use App\Support\ServerSettings;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

afterEach(fn () => File::delete(config('server.settings_path')));

/**
 * A Word document of one question with one embedded file.
 */
function docxWithEmbeddedFile(string $name, string $contents): UploadedFile
{
    $path = (string) tempnam(sys_get_temp_dir(), 'docx');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('word/_rels/document.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId9" Target="media/'.$name.'"/></Relationships>');
    $zip->addFromString('word/media/'.$name, $contents);
    $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><w:body><w:p><w:r><w:t>1. Apa isi gambar ini?</w:t></w:r><w:r><w:drawing><a:blip r:embed="rId9"/></w:drawing></w:r></w:p><w:p><w:r><w:t>A. Kucing</w:t></w:r></w:p><w:p><w:r><w:t>B. Anjing</w:t></w:r></w:p><w:p><w:r><w:t>Jawaban: B</w:t></w:r></w:p></w:body></w:document>');
    $zip->close();

    return new UploadedFile($path, 'soal.docx', null, null, true);
}

test('a Word document cannot place a page with scripts among the public files', function (string $name, string $contents) {
    Storage::fake('public');

    $this->actingAs(User::factory()->create(['role' => 'guru']))
        ->postJson(route('questions.import'), ['file' => docxWithEmbeddedFile($name, $contents)])
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonFragment(['Gambar "'.$name.'" dilewati karena formatnya tidak didukung. Ubah menjadi PNG atau JPG di Word, lalu impor ulang.']);

    expect(Storage::disk('public')->allFiles())->toBe([]);
})->with([
    'HTML' => ['image1.html', '<html><script>alert(1)</script></html>'],
    'SVG' => ['image1.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
    'HTML named as a picture' => ['image1.png', '<html><script>alert(1)</script></html>'],
]);

test('a picture in a Word document is stored under the extension of its content', function () {
    Storage::fake('public');
    $image = UploadedFile::fake()->image('foto.png', 4, 4);

    $this->actingAs(User::factory()->create(['role' => 'guru']))
        ->postJson(route('questions.import'), ['file' => docxWithEmbeddedFile('image1.html', (string) file_get_contents($image->getRealPath()))])
        ->assertOk()
        ->assertJsonPath('questions.0.media.0.type', 'image');

    expect(Storage::disk('public')->allFiles())->toHaveCount(1)
        ->and(Storage::disk('public')->allFiles()[0])->toEndWith('.png');
});

test('a small file that claims to be an enormous picture is never opened', function () {
    Storage::fake('public');
    $header = pack('N', 50_000).pack('N', 50_000)."\x08\x02\x00\x00\x00";
    $chunk = fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
    $bomb = "\x89PNG\r\n\x1a\n".$chunk('IHDR', $header).$chunk('IDAT', (string) gzcompress(str_repeat("\0", 1000))).$chunk('IEND', '');

    $path = app(ImageOptimizationService::class)->optimizeAndStoreBytes($bomb, 'png', 'media', 'public');

    expect($path)->toEndWith('.png')
        ->and(Storage::disk('public')->get($path))->toBe($bomb);
});

test('ffmpeg only ever opens the file that was sent, never an address named in it', function () {
    Process::fake(['*' => Process::result('{}')]);
    config(['services.ffmpeg' => ['enabled' => true, 'ffmpeg' => '/bin/true', 'ffprobe' => '/bin/true']]);

    app(AudioCompressor::class)->probe('/tmp/rekaman.mp3');

    Process::assertRan(fn ($process): bool => str_contains(implode(' ', (array) $process->command), '-protocol_whitelist file'));
});

test('every page tells the browser not to be framed or to guess file types', function () {
    $this->get(route('login'))
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Content-Security-Policy', "base-uri 'self'; object-src 'none'; frame-ancestors 'self'")
        ->assertHeaderMissing('Strict-Transport-Security');

    expect($this->get('/halaman-yang-tidak-ada')->headers->get('X-Frame-Options'))->toBe('SAMEORIGIN');
});

test('only the public domain is told to always use HTTPS', function () {
    app(ServerSettings::class)->savePublicAddress(ServerSettings::PUBLIC_DIRECT, 'ujian.sekolah.sch.id');

    $this->get('https://ujian.sekolah.sch.id/login')->assertHeader('Strict-Transport-Security', 'max-age=15552000');
    $this->get('https://192.168.1.10/login')->assertHeaderMissing('Strict-Transport-Security');
    $this->get('http://ujian.sekolah.sch.id/login')->assertHeaderMissing('Strict-Transport-Security');
});

test('the profile page never holds the IDs of the sessions', function () {
    $user = User::factory()->create(['role' => 'guru']);
    DB::table('sessions')->insert(['id' => 'rahasia-sesi-perangkat-lain', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);

    $response = $this->actingAs($user)->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->has('sessions', 1));

    expect($response->getContent())->not->toContain('rahasia-sesi-perangkat-lain');
});

test('an error on the reset page is recorded without the token of the link', function () {
    $request = Request::create('/reset-password/token-rahasia?email=guru@sekolah.test');
    $request->setRouteResolver(fn () => app('router')->getRoutes()->getByName('password.reset'));
    app()->instance('request', $request);

    app(ServerErrorRecorder::class)->record(new RuntimeException('Rusak'));

    expect(ServerError::query()->value('last_url'))->toBe('/reset-password/***?email=guru@sekolah.test');
});

test('students can upload only so many files a minute', function () {
    Storage::fake('local');
    $quizForm = QuizForm::factory()->create([
        'published_at' => now(),
        'questions' => [['id' => 7, 'title' => 'Kirim foto', 'type' => 'File upload', 'required' => false]],
    ]);
    $session = startedAttempt($quizForm, User::factory()->create(['role' => 'siswa', 'nis' => '90010001']));
    $this->actingAs($session->user);

    foreach (range(1, 31) as $attempt) {
        $response = $this->postJson(route('forms.answer-files.store', $quizForm->slug), ['session_token' => $session->session_token, 'question_id' => '7']);
    }

    $response->assertTooManyRequests();
    expect(AnswerFile::query()->count())->toBe(0);
});

test('Kesehatan Server warns while the example admin still has its known password', function () {
    (new DatabaseSeeder)->run();
    $admin = User::query()->where('email', DatabaseSeeder::ADMIN_EMAIL)->sole();
    $checks = fn () => collect($this->actingAs($admin)->get(route('server-health.index'))->inertiaProps('health.checks'))->pluck('tone', 'key');

    expect($checks()->get('sample_admin'))->toBe('bad');

    $admin->update(['password' => 'kata-sandi-yang-baru']);
    $this->flushSession();
    expect($checks()->has('sample_admin'))->toBeFalse();
});
