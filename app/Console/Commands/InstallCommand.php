<?php

namespace App\Console\Commands;

use App\Services\Installer;
use App\Services\ServerAddress;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Throwable;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

class InstallCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:install
                            {--school= : Nama sekolah}
                            {--name= : Nama admin}
                            {--email= : Email admin untuk masuk}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Pasang server baru dari Terminal: isi database dan buat akun admin (seperti halaman /pasang)';

    /**
     * Execute the console command.
     */
    public function handle(Installer $installer, ServerAddress $address): int
    {
        if (! $installer->isDatabaseReady()) {
            $this->error('Database belum tersambung. Isi DB_HOST, DB_DATABASE, DB_USERNAME, dan DB_PASSWORD di .env, atau pakai halaman pemasangan: php artisan app:setup-link.');

            return self::FAILURE;
        }

        if (! $installer->isOpen()) {
            $this->error('Server ini sudah dipasang. Tambah admin lain lewat Pengaturan › Pengguna.');

            return self::FAILURE;
        }

        $isAsking = $this->input->isInteractive();
        $generated = $isAsking ? null : Str::password(16, symbols: false);
        $details = [
            'school' => $this->answer('school', 'Nama sekolah'),
            'name' => $this->answer('name', 'Nama Anda'),
            'email' => Str::lower($this->answer('email', 'Email untuk masuk')),
            'password' => $generated ?? password('Kata sandi (minimal 8 karakter)', required: 'Buat kata sandi.'),
        ];

        $validator = Validator::make($details, [
            'school' => ['required', 'string', 'max:150'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255', Password::defaults()],
        ], [
            'school.required' => 'Nama sekolah belum diisi (--school).',
            'name.required' => 'Nama admin belum diisi (--name).',
            'email.required' => 'Email admin belum diisi (--email).',
            'email.email' => 'Email admin tidak valid.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::INVALID;
        }

        try {
            $installer->install($details);
        } catch (Throwable $exception) {
            $this->error('Pemasangan belum selesai: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info('✓ Falcon Forms siap dipakai: '.$address->ownUrl());
        if ($generated !== null) {
            $this->line("  Masuk dengan {$details['email']}, kata sandi {$generated}. Ganti setelah masuk.");
        }

        return self::SUCCESS;
    }

    protected function answer(string $option, string $question): string
    {
        $given = $this->option($option);

        if (is_string($given) && trim($given) !== '') {
            return trim($given);
        }

        return $this->input->isInteractive() ? trim(text($question, required: 'Bagian ini perlu diisi.')) : '';
    }
}
