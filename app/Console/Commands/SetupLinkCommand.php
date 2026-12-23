<?php

namespace App\Console\Commands;

use App\Services\Installer;
use App\Services\ServerAddress;
use Illuminate\Console\Command;

class SetupLinkCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:setup-link
                            {--only-url : Hanya tautannya, untuk dibuka oleh skrip}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Tampilkan tautan pemasangan (berisi kodenya) untuk server yang belum dipasang';

    /**
     * Execute the console command.
     */
    public function handle(Installer $installer, ServerAddress $address): int
    {
        $isOpen = $installer->isOpen();
        $path = $isOpen ? route('installer.show', ['kode' => $installer->setupCode()], false) : '/';
        $url = $address->ownUrl().$path;

        if ($this->option('only-url')) {
            $this->line($url);

            return self::SUCCESS;
        }

        if (! $isOpen) {
            $this->info("Server ini sudah dipasang. Buka: {$url}");

            return self::SUCCESS;
        }

        $this->line(' Buka tautan ini di browser untuk menyelesaikan pemasangan:');
        $this->newLine();
        $this->line("   <fg=yellow;options=bold>{$url}</>");

        foreach ($address->lanAddresses() as $lanAddress) {
            $this->line("   <fg=yellow>{$address->urlOf($lanAddress)}{$path}</>  (dari perangkat lain)");
        }

        $this->newLine();
        $this->line(" Server menyala di alamat lain? Buka alamat itu, lalu masukkan kode: <fg=yellow;options=bold>{$installer->setupCode()}</>");
        $this->line(' Tautan dan kode ini hanya untuk Anda: siapa pun yang memegangnya dapat membuat akun admin.');

        return self::SUCCESS;
    }
}
