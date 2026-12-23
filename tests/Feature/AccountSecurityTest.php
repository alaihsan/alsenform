<?php

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

test('importing students never changes the account of a teacher or an admin', function (array $attributes) {
    $staff = User::factory()->create(['nis' => '80010001', 'email' => 'staf@sekolah.test', ...$attributes]);

    $this->actingAs(User::factory()->create(['role' => 'guru']))
        ->postJson(route('students.import'), ['students' => [
            ['nis' => '80010001', 'name' => 'Diambil Alih', 'kelas' => '7A', 'email' => 'penyerang@luar.test'],
        ]])
        ->assertOk()
        ->assertJsonPath('data.created', 0)
        ->assertJsonPath('data.updated', 0)
        ->assertJsonPath('data.skipped', 1);

    expect($staff->fresh())
        ->email->toBe('staf@sekolah.test')
        ->role->toBe($attributes['role'])
        ->name->not->toBe('Diambil Alih');
})->with([
    'admin' => [['role' => 'admin', 'is_admin' => true]],
    'guru' => [['role' => 'guru', 'is_admin' => false]],
]);

test('importing students keeps an email that belongs to someone else', function () {
    $owner = User::factory()->create(['email' => 'milik@sekolah.test']);
    $student = User::factory()->create(['role' => 'siswa', 'nis' => '80010002', 'email' => null]);

    $this->actingAs($owner)
        ->postJson(route('students.import'), ['students' => [
            ['nis' => '80010002', 'name' => 'Siswa Lama', 'kelas' => '7A', 'email' => 'milik@sekolah.test'],
            ['nis' => '80010003', 'name' => 'Siswa Baru', 'kelas' => '7A', 'email' => 'milik@sekolah.test'],
        ]])
        ->assertOk()
        ->assertJsonPath('data.created', 1)
        ->assertJsonPath('data.updated', 1);

    expect($student->fresh())->name->toBe('Siswa Lama')->email->toBeNull()
        ->and(User::query()->where('nis', '80010003')->sole()->email)->toBeNull();
});

test('importing students refuses rows that are not student data', function (mixed $row) {
    $this->actingAs(User::factory()->create(['role' => 'guru']))
        ->postJson(route('students.import'), ['students' => [$row]])
        ->assertUnprocessable();

    expect(User::query()->where('role', 'siswa')->count())->toBe(0);
})->with([
    'text instead of a row' => ['bukan baris'],
    'no NIS' => [['name' => 'Tanpa NIS']],
    'a list as name' => [['nis' => '80010004', 'name' => ['a', 'b']]],
    'an invalid email' => [['nis' => '80010004', 'name' => 'Siswa', 'email' => 'bukan-email']],
]);

test('the password of a teacher or an admin is never reset to their NIS', function () {
    $teacher = User::factory()->create(['role' => 'guru', 'nis' => '80010005']);

    $this->actingAs(User::factory()->create(['role' => 'admin', 'is_admin' => true]))
        ->post(route('users.reset-password', $teacher))
        ->assertSessionHasErrors('error');

    expect(Hash::check('password', $teacher->fresh()->password))->toBeTrue();
});

test('teachers and admins get a password of at least eight characters', function (string $role) {
    $this->actingAs(User::factory()->create(['role' => 'admin', 'is_admin' => true]));

    $this->post(route('users.store'), ['role' => $role, 'name' => 'Staf Baru', 'nip' => '1987001', 'email' => 'baru@sekolah.test', 'password' => 'abc1234'])
        ->assertSessionHasErrors('password');

    $staff = User::factory()->create(['role' => $role, 'is_admin' => $role === 'admin']);

    $this->post(route('users.change-password', $staff), ['password' => 'abc1234'])->assertSessionHasErrors('password');
    $this->post(route('users.change-password', $staff), ['password' => 'abc12345'])->assertSessionHasNoErrors();
})->with(['guru', 'admin']);

test('a session opened with the old password ends when the password changes', function () {
    $user = User::factory()->create(['role' => 'guru']);

    $this->post(route('login'), ['identifier' => $user->fresh()->nip ?? tap($user)->update(['nip' => '1987002'])->nip, 'password' => 'password']);
    $this->get(route('dashboard'))->assertOk();

    $user->fresh()->update(['password' => Hash::make('kata-sandi-baru')]);
    auth()->forgetGuards();

    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

test('changing the own password keeps the session that changed it', function () {
    $user = User::factory()->create(['role' => 'guru', 'nip' => '1987003']);

    $this->post(route('login'), ['identifier' => '1987003', 'password' => 'password']);
    $this->put(route('password.update'), ['current_password' => 'password', 'password' => 'kata-sandi-baru', 'password_confirmation' => 'kata-sandi-baru'])
        ->assertSessionHasNoErrors();
    auth()->forgetGuards();

    $this->get(route('dashboard'))->assertOk();
    expect(Hash::check('kata-sandi-baru', $user->fresh()->password))->toBeTrue();
});

test('the link to reset a password never leads to an address the sender made up', function () {
    Notification::fake();
    config(['app.url' => 'http://falcon.intranet:2026']);
    $user = User::factory()->create(['email' => 'guru@sekolah.test']);

    $this->withServerVariables(['HTTP_HOST' => 'jahat.example'])
        ->post('http://jahat.example/forgot-password', ['email' => 'guru@sekolah.test']);

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
        $url = $notification->toMail($user)->viewData['url'];

        return str_starts_with($url, 'http://falcon.intranet:2026/reset-password/');
    });
});

test('an account with an unknown role is not treated as a teacher', function () {
    $unknown = User::factory()->create(['role' => 'tamu', 'nis' => null]);

    expect(Gate::forUser($unknown)->allows('teacher-or-admin'))->toBeFalse()
        ->and(Gate::forUser(User::factory()->create(['role' => 'guru']))->allows('teacher-or-admin'))->toBeTrue()
        ->and(Gate::forUser(User::factory()->create(['role' => 'admin']))->allows('teacher-or-admin'))->toBeTrue();
});

test('guessing the password of many accounts from one address is stopped', function () {
    // One failure is counted against the address, whatever account it was for.
    $this->post(route('login'), ['identifier' => '99001', 'password' => 'tebakan']);
    expect(RateLimiter::attempts('login-address|127.0.0.1'))->toBe(1);

    RateLimiter::increment('login-address|127.0.0.1', 60, 99);
    $this->post(route('login'), ['identifier' => '99001000', 'password' => 'tebakan'])->assertSessionHasErrors('identifier');

    expect(session('errors')->first('identifier'))->toContain('Terlalu banyak');
});

test('asking for a reset link, resetting and confirming a password are limited', function () {
    foreach (range(1, 6) as $attempt) {
        $response = $this->post(route('password.email'), ['email' => 'siapa@sekolah.test']);
    }
    $response->assertTooManyRequests();

    foreach (range(1, 11) as $attempt) {
        $response = $this->post(route('password.store'), ['token' => 'x', 'email' => 'siapa@sekolah.test', 'password' => 'password', 'password_confirmation' => 'password']);
    }
    $response->assertTooManyRequests();

    $this->actingAs(User::factory()->create());
    foreach (range(1, 7) as $attempt) {
        $response = $this->post('/confirm-password', ['password' => 'salah']);
    }
    $response->assertTooManyRequests();
});

test('the seeder never creates an admin with a known password on a real server', function () {
    $this->app['env'] = 'production';

    (new DatabaseSeeder)->run();

    expect(User::query()->count())->toBe(0);
});
