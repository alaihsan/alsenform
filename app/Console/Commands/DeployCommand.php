<?php

namespace App\Console\Commands;

use App\Services\LocalCi;
use App\Services\LocalDeploy;
use Illuminate\Console\Command;

class DeployCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'deploy
                            {--restart : Jalankan ulang lan:serve sesudahnya (bila kode lan:serve atau perawatan hariannya berubah)}
                            {--force : Tetap jalan walau siswa sedang mengerjakan dan database diubah atau server dijalankan ulang}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'CD lokal: pasang kode folder ini ke server setelah lolos CI lokal (build tampilan, manifest aman, database, cek server)';

    /**
     * Execute the console command.
     */
    public function handle(LocalDeploy $deploy): int
    {
        $this->line('Deploy: kode harus lolos CI lokal dulu.');

        $result = $deploy->run(
            (bool) $this->option('restart'),
            (bool) $this->option('force'),
            fn (array $step) => $this->line('  '.LocalCi::describeStep($step)),
            fn (array $step) => $this->line('    <fg=gray>CI</> '.LocalCi::describeStep($step)),
        );

        if ($result['status'] === 'passed') {
            $this->info('✓ Terpasang. Halaman yang dibuka sesudah ini memakai versi baru; ujian yang sedang terbuka tetap berjalan.');
            if ($result['backup']) {
                $this->line('  Kembalikan tampilan sebelumnya: php artisan deploy:rollback');
            }

            return self::SUCCESS;
        }

        $this->error('✗ Deploy berhenti. Server tetap memakai tampilan sebelumnya kecuali tertulis lain di atas.');

        return self::FAILURE;
    }
}
