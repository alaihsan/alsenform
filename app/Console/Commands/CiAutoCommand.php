<?php

namespace App\Console\Commands;

use App\Services\LocalCiWatch;
use Illuminate\Console\Command;
use RuntimeException;

class CiAutoCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ci:auto {--off : Matikan CI/CD otomatis}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Nyalakan CI/CD otomatis: tiap menit kode yang sudah tenang dites, commit yang lolos dipasang ke server (tidak saat ujian)';

    /**
     * Execute the console command.
     */
    public function handle(LocalCiWatch $watch): int
    {
        if ($this->option('off')) {
            $watch->uninstall();
            $this->info('✓ CI/CD otomatis dimatikan. Tes dan pasang manual: php artisan ci:run, php artisan deploy.');

            return self::SUCCESS;
        }

        try {
            $watch->install();
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $quiet = (int) config('cicd.quiet_seconds');
        $this->info('✓ CI/CD otomatis menyala (LaunchAgent '.LocalCiWatch::LABEL.', juga setelah komputer dinyalakan ulang):');
        $this->line('  • Kode yang tidak berubah lagi selama '.($quiet % 60 === 0 ? ($quiet / 60).' menit' : "{$quiet} detik").' dites CI lokal sekali.');
        $this->line(config('cicd.auto_deploy')
            ? '  • Commit di branch '.config('cicd.deploy_branch').' yang lolos CI dipasang ke server sendiri; perubahan yang belum di-commit tidak.'
            : '  • Deploy otomatis dimatikan (CI_AUTO_DEPLOY=false): pasang dengan php artisan deploy.');
        $this->line('  • Selama ada siswa mengerjakan ujian, tes dan pemasangan menunggu ujian selesai.');
        $this->line('  • Hasilnya: notifikasi macOS, php artisan ci:status, dan Kesehatan Server. Matikan: php artisan ci:auto --off');

        return self::SUCCESS;
    }
}
