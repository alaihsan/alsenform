<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class CiHooksCommand extends Command
{
    /**
     * Written in the hooks this command makes: a hook without it belongs to someone else.
     */
    public const MARKER = '# alsenform-ci';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ci:hooks {--remove : Lepas hook CI lokal dari git}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Pasang hook git: tiap commit dites CI lokal di latar belakang, dan push dibatalkan bila CI gagal';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $directory = (string) config('cicd.git_hooks');

        if (! is_dir(dirname($directory))) {
            $this->error("Folder git tidak ditemukan: {$directory}");

            return self::FAILURE;
        }

        File::ensureDirectoryExists($directory);
        $hooks = ['post-commit' => $this->postCommit(), 'pre-push' => $this->prePush()];

        foreach (array_keys($hooks) as $name) {
            $path = $directory.'/'.$name;
            if (is_file($path) && ! str_contains((string) file_get_contents($path), self::MARKER)) {
                $this->error("Hook {$name} sudah ada dan bukan buatan CI lokal: {$path}. Gabungkan sendiri, atau pindahkan dulu.");

                return self::FAILURE;
            }
        }

        if ($this->option('remove')) {
            foreach (array_keys($hooks) as $name) {
                File::delete($directory.'/'.$name);
            }
            $this->info('✓ Hook CI lokal dilepas dari git.');

            return self::SUCCESS;
        }

        foreach ($hooks as $name => $script) {
            File::put($directory.'/'.$name, $script);
            chmod($directory.'/'.$name, 0755);
        }

        $this->info('✓ Hook CI lokal terpasang:');
        $this->line('  post-commit  tiap commit dites di latar belakang (hasilnya: php artisan ci:status)');
        $this->line('  pre-push     push ke GitHub dibatalkan bila CI gagal (lewati sekali: git push --no-verify)');

        return self::SUCCESS;
    }

    protected function postCommit(): string
    {
        return <<<SH
            #!/bin/sh
            {$this->header()}
            # Tiap commit dites CI lokal di latar belakang; commit tidak menunggu. Hasil: php artisan ci:status
            cd "\$(git rev-parse --show-toplevel)" || exit 0
            nohup {$this->artisan()} ci:run --commit="\$(git rev-parse HEAD)" --trigger=commit </dev/null >/dev/null 2>&1 &
            exit 0

            SH;
    }

    protected function prePush(): string
    {
        return <<<SH
            #!/bin/sh
            {$this->header()}
            # Push dibatalkan bila commit yang dikirim belum lolos CI lokal. Lewati sekali: git push --no-verify
            cd "\$(git rev-parse --show-toplevel)" || exit 1
            zero=0000000000000000000000000000000000000000
            while read local_ref local_sha remote_ref remote_sha; do
                [ "\$local_sha" = "\$zero" ] && continue
                echo "CI lokal: mengetes \$local_ref sebelum push..."
                if ! {$this->artisan()} ci:run --commit="\$local_sha" --trigger=push </dev/null; then
                    echo "Push dibatalkan: CI lokal gagal. Lihat php artisan ci:status, perbaiki, lalu commit dan push lagi."
                    exit 1
                fi
            done
            exit 0

            SH;
    }

    protected function header(): string
    {
        // Git runs hooks with a short PATH: the one of this terminal, so php, composer and npx are found.
        return self::MARKER.': dipasang oleh php artisan ci:hooks (lepas: php artisan ci:hooks --remove)'."\n"
            .'PATH='.escapeshellarg((string) getenv('PATH')).'; export PATH';
    }

    protected function artisan(): string
    {
        return escapeshellarg(PHP_BINARY).' artisan';
    }
}
