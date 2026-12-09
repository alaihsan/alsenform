<?php

namespace App\Console\Commands;

use App\Services\LocalCi;
use Illuminate\Console\Command;
use RuntimeException;

class CiRunCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ci:run
                            {--commit= : Tes commit ini (mis. HEAD), bukan isi folder server sekarang}
                            {--again : Tes lagi walau kode ini sudah pernah lolos}
                            {--trigger=manual : Yang memicu: manual, commit, push atau deploy}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'CI lokal: cek Pint, ESLint, Prettier, build Vite dan semua tes Pest di salinan kode terpisah (folder server tidak disentuh)';

    /**
     * Execute the console command.
     */
    public function handle(LocalCi $ci): int
    {
        try {
            $code = filled($this->option('commit')) ? $ci->commit((string) $this->option('commit')) : $ci->workingCopy();
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $what = $code['source'] === 'commit'
            ? 'commit '.substr((string) $code['commit'], 0, 7)
            : 'isi folder ini (commit '.substr((string) $code['commit'], 0, 7).' dan perubahan yang belum di-commit)';
        $this->line("CI lokal: mengetes {$what} di ".str($ci->workspace())->after(base_path().'/'));

        if ($ci->isRunning()) {
            $this->line('<fg=yellow>Menunggu CI lain selesai...</>');
        }

        try {
            $run = $ci->run(
                $code,
                (string) $this->option('trigger'),
                (bool) $this->option('again'),
                fn (array $step) => $this->line('  '.LocalCi::describeStep($step)),
            );
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($run['reused'] ?? false) {
            $this->info("✓ Kode ini sudah lolos CI ({$run['id']}). Tidak dites ulang; pakai --again untuk mengetes lagi.");

            return self::SUCCESS;
        }

        $log = str($ci->logPath($run['id']))->after(base_path().'/');

        if ($run['status'] === 'passed') {
            $this->info('✓ CI LOLOS dalam '.round((float) $run['seconds'])." dtk ({$run['id']}). Pasang ke server: php artisan deploy");

            return self::SUCCESS;
        }

        $this->error("✗ CI GAGAL ({$run['id']}). Rincian: {$log}");

        return self::FAILURE;
    }
}
