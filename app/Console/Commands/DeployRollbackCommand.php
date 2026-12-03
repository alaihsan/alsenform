<?php

namespace App\Console\Commands;

use App\Services\LocalDeploy;
use Illuminate\Console\Command;
use RuntimeException;

class DeployRollbackCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'deploy:rollback {backup? : Nama folder backup (build-manifest-...); bawaan: yang terbaru}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Kembalikan tampilan ke sebelum deploy terakhir (manifest yang di-backup)';

    /**
     * Execute the console command.
     */
    public function handle(LocalDeploy $deploy): int
    {
        $backups = $deploy->manifestBackups();
        $chosen = $this->argument('backup') ?? (isset($backups[0]) ? basename($backups[0]) : null);

        if ($chosen === null) {
            $this->error('Belum ada backup manifest.');

            return self::FAILURE;
        }

        if (! $this->confirm("Kembalikan tampilan ke {$chosen}?", true)) {
            return self::FAILURE;
        }

        try {
            $used = $deploy->rollback($this->argument('backup'));
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('✓ Tampilan dikembalikan ke '.basename($used).'. Halaman yang dibuka sesudah ini memakainya.');

        return self::SUCCESS;
    }
}
