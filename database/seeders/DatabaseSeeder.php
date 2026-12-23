<?php

namespace Database\Seeders;

use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public const ADMIN_EMAIL = 'superadmin@falconforms.test';

    public const ADMIN_PASSWORD = 'superadmin';

    /**
     * Seed the application's database with accounts to try it out. Their passwords are known to
     * everyone who reads this file, so they are never made on a real server.
     */
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            $this->command?->warn('Akun contoh hanya dibuat di APP_ENV=local. Untuk server sekolah, buat admin lewat halaman pemasangan (/pasang) atau php artisan app:install.');

            return;
        }

        // User::factory(10)->create();

        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        User::factory()->create([
            'name' => 'superadmin',
            'email' => self::ADMIN_EMAIL,
            'password' => bcrypt(self::ADMIN_PASSWORD),
            'is_admin' => true,
        ]);
    }
}
