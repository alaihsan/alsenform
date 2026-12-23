<?php

namespace App\Console\Commands;

use App\Services\CloudflareTunnel;
use Illuminate\Console\Command;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use Symfony\Component\Process\ExecutableFinder;

class RunTunnelCommand extends Command
{
    /**
     * Seconds between two looks at the settings: a change on Alamat Server is followed this fast.
     */
    protected const INTERVAL = 5;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tunnel:run
                            {--once : Periksa satu kali lalu berhenti (untuk pengujian)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Menjaga Cloudflare Tunnel domain publik tetap menyala, sesuai halaman Alamat Server';

    protected ?InvokedProcess $process = null;

    protected ?string $runningToken = null;

    protected bool $isStopping = false;

    /**
     * Execute the console command.
     */
    public function handle(CloudflareTunnel $tunnel): int
    {
        $this->trap([SIGINT, SIGTERM], function (): void {
            $this->isStopping = true;
        });

        do {
            $this->follow($tunnel);

            if ($this->option('once')) {
                break;
            }

            Sleep::for(self::INTERVAL)->seconds();
        } while (! $this->isStopping);

        $this->stop();
        $tunnel->forget();

        return self::SUCCESS;
    }

    /**
     * Brings cloudflared in line with the settings: started, stopped, or started again with another
     * token or after it ended by itself.
     */
    protected function follow(CloudflareTunnel $tunnel): void
    {
        $token = $tunnel->wantedToken();

        if ($token === null) {
            if ($this->process !== null) {
                $this->info('Cloudflare Tunnel dimatikan dari halaman Alamat Server.');
            }
            $this->stop();
            $tunnel->record(CloudflareTunnel::STANDBY);

            return;
        }

        if ($this->process !== null && ($token !== $this->runningToken || ! $this->process->running())) {
            $this->stop();
        }

        if ($this->process === null) {
            $program = $this->program();

            if ($program === null) {
                $this->error('cloudflared belum terpasang. Mac: brew install cloudflared.');
                $tunnel->record(CloudflareTunnel::MISSING_PROGRAM);

                return;
            }

            // The token goes through the environment: on the command line every user could read it.
            $this->process = Process::forever()
                ->env(['TUNNEL_TOKEN' => $token])
                ->start([$program, 'tunnel', '--no-autoupdate', '--metrics', (string) config('server.tunnel_metrics'), 'run'], fn (string $type, string $output) => $this->output->write($output));
            $this->runningToken = $token;
            $this->info('Cloudflare Tunnel dinyalakan.');
        }

        $tunnel->record($tunnel->isConnected() ? CloudflareTunnel::CONNECTED : CloudflareTunnel::CONNECTING);
    }

    protected function stop(): void
    {
        if ($this->process?->running()) {
            $this->process->signal(SIGTERM);
            $this->process->wait();
        }

        $this->process = null;
        $this->runningToken = null;
    }

    protected function program(): ?string
    {
        $configured = (string) config('server.cloudflared');

        return is_executable($configured) ? $configured : (new ExecutableFinder)->find($configured, null, ['/opt/homebrew/bin', '/usr/local/bin']);
    }
}
