<?php

namespace App\Console\Commands;

use App\Services\LocalCi;
use App\Services\LocalCiWatch;
use App\Services\LocalDeploy;
use App\Support\DisplayTime;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use RuntimeException;

class CiStatusCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ci:status {--limit=5 : Banyaknya run terakhir yang ditampilkan}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Hasil CI lokal terakhir, apakah kode di folder ini sudah lolos, dan deploy terakhir';

    /**
     * Execute the console command.
     */
    public function handle(LocalCi $ci, LocalDeploy $deploy, LocalCiWatch $watch): int
    {
        try {
            $tree = $ci->workingCopy()['tree'];
            $passed = $ci->passedRun($tree);
            $this->line($passed !== null
                ? "<fg=green>✓ Kode di folder ini lolos CI</> ({$passed['id']})."
                : '<fg=yellow>! Kode di folder ini belum lolos CI.</> Jalankan: php artisan ci:run');
        } catch (RuntimeException $exception) {
            $this->warn($exception->getMessage());
        }

        if ($ci->isRunning()) {
            $this->line('<fg=yellow>… Sebuah CI sedang berjalan.</>');
        }

        $state = $watch->state();
        $this->line($watch->isInstalled()
            ? 'Otomatis: <fg=green>menyala</>'.(isset($state['message'], $state['checked_at']) ? ' — '.$state['message'].' (dicek '.DisplayTime::format(Carbon::parse($state['checked_at']), 'H:i').')' : '')
            : 'Otomatis: mati (nyalakan: php artisan ci:auto)');

        $runs = $ci->runs(max(1, (int) $this->option('limit')));

        if ($runs === []) {
            $this->line('Belum ada run CI.');
        } else {
            $this->newLine();
            $this->table(['Run', 'Kode', 'Dipicu', 'Hasil', 'Lama', 'Catatan'], array_map(fn (array $run): array => [
                $run['id'],
                ($run['source'] === 'commit' ? 'commit ' : 'folder @ ').substr((string) $run['commit'], 0, 7),
                $run['trigger'],
                $this->result($run['status']),
                $run['seconds'] !== null ? round((float) $run['seconds']).' dtk' : '',
                collect($run['steps'])->where('status', 'failed')->map(fn (array $step): string => "{$step['label']}: {$step['summary']}")->implode('; '),
            ], $runs));

            $latest = $runs[0];
            if ($latest['status'] === 'failed') {
                $this->line('Rincian run terakhir: '.str($ci->logPath($latest['id']))->after(base_path().'/'));
            }
        }

        $last = $deploy->latest();
        $this->newLine();
        $this->line($last === null
            ? 'Belum ada deploy lewat php artisan deploy.'
            : 'Deploy terakhir'.(($last['trigger'] ?? 'manual') === 'auto' ? ' (otomatis)' : '').': '.$this->result($last['status']).', '.DisplayTime::format(Carbon::parse($last['started_at']), 'j M Y H:i')
                .', commit '.substr((string) $last['commit'], 0, 7)
                .collect($last['steps'])->where('status', 'failed')->map(fn (array $step): string => " — {$step['label']}: {$step['summary']}")->implode(''));

        return self::SUCCESS;
    }

    protected function result(string $status): string
    {
        return match ($status) {
            'passed' => 'lolos',
            'failed' => 'gagal',
            'running' => 'berjalan',
            'interrupted' => 'terputus',
            default => $status,
        };
    }
}
