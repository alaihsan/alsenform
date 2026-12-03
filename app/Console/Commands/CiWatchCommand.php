<?php

namespace App\Console\Commands;

use App\Services\LocalCiWatch;
use Illuminate\Console\Command;
use RuntimeException;

class CiWatchCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ci:watch';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Satu putaran CI/CD otomatis (dijalankan tiap menit oleh php artisan ci:auto): tes kode yang sudah tenang, pasang commit yang lolos';

    /**
     * Execute the console command.
     */
    public function handle(LocalCiWatch $watch): int
    {
        try {
            $result = $watch->tick();
        } catch (RuntimeException $exception) {
            $this->error('['.now()->format('Y-m-d H:i').'] '.$exception->getMessage());

            return self::FAILURE;
        }

        // The LaunchAgent writes this to storage/logs/ci_watch.log every minute: only news.
        if ($result['changed'] || $this->output->isVerbose()) {
            $this->line('['.now()->format('Y-m-d H:i').'] '.$result['message']);
        }

        return self::SUCCESS;
    }
}
