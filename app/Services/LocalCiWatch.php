<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Automatic CI/CD: php artisan ci:watch, run every minute by a LaunchAgent (php artisan ci:auto).
 *
 * Code is checked once it stopped changing for a while (cicd.quiet_seconds), not on every saved
 * file: a change is a dozen files saved one after another, and the code in between is half done.
 * A commit that passed goes live by itself: the commit says "this is ready". Code that is not
 * committed never does, and nothing runs while students are working on an exam.
 */
class LocalCiWatch
{
    public const LABEL = 'com.alsenform.ci';

    /** How often the LaunchAgent looks, in seconds. */
    public const INTERVAL = 60;

    public function __construct(
        protected LocalCi $ci,
        protected LocalDeploy $deploy,
    ) {}

    /**
     * One look at the code.
     *
     * @return array{action: string, message: string, changed: bool}
     */
    public function tick(): array
    {
        if ($this->ci->isRunning()) {
            return $this->note('busy', 'CI lain sedang berjalan.');
        }

        $code = $this->ci->workingCopy();
        $state = $this->state();

        if (($state['tree'] ?? null) !== $code['tree']) {
            $this->saveState(['tree' => $code['tree'], 'seen_at' => now()->toIso8601String()]);

            return $this->note('changed', 'Kode berubah: CI berjalan setelah kode tidak berubah '.$this->minutes($this->quietSeconds()).'.');
        }

        $run = $this->ci->finishedRun($code['tree']);

        if ($run === null) {
            $quietFor = Carbon::parse($state['seen_at'])->diffInSeconds(now());
            if ($quietFor < $this->quietSeconds()) {
                return $this->note('waiting', 'Kode berubah: CI berjalan setelah kode tidak berubah '.$this->minutes($this->quietSeconds()).'.');
            }

            if (($working = $this->deploy->workingExams()) > 0) {
                return $this->note('exam', "{$working} siswa sedang mengerjakan ujian: CI menunggu ujian selesai.");
            }

            $run = $this->ci->run($code, 'auto');

            if ($run['status'] !== 'passed') {
                $failed = collect($run['steps'])->firstWhere('status', 'failed');
                $this->notify('CI gagal', ($failed['label'] ?? 'CI').': '.($failed['summary'] ?? 'lihat php artisan ci:status'));
            }
        }

        if ($run['status'] !== 'passed') {
            return $this->note('failed', 'CI gagal untuk kode ini ('.$run['id'].'). Perbaiki kodenya; CI berjalan lagi sendiri.');
        }

        return $this->deployIfCommitted($code);
    }

    /**
     * Whether the LaunchAgent is installed.
     */
    public function isInstalled(): bool
    {
        return is_file($this->plistPath());
    }

    public function plistPath(): string
    {
        return rtrim((string) config('cicd.launch_agents'), '/').'/'.self::LABEL.'.plist';
    }

    /**
     * Install the LaunchAgent and start it now; it also starts at every login.
     */
    public function install(): void
    {
        File::ensureDirectoryExists(dirname($this->plistPath()));
        File::put($this->plistPath(), $this->plist());

        Process::timeout(30)->run(['launchctl', 'bootout', 'gui/'.posix_getuid().'/'.self::LABEL]);
        $loaded = Process::timeout(30)->run(['launchctl', 'bootstrap', 'gui/'.posix_getuid(), $this->plistPath()]);

        if (! $loaded->successful()) {
            throw new RuntimeException('LaunchAgent tidak bisa dijalankan: '.trim($loaded->errorOutput() ?: $loaded->output()));
        }
    }

    /**
     * Stop the LaunchAgent and remove it.
     */
    public function uninstall(): void
    {
        Process::timeout(30)->run(['launchctl', 'bootout', 'gui/'.posix_getuid().'/'.self::LABEL]);
        File::delete($this->plistPath());
    }

    /**
     * What the last look found.
     *
     * @return array<string, mixed>
     */
    public function state(): array
    {
        return json_decode((string) @file_get_contents($this->ci->path('watch.json')), true) ?: [];
    }

    /**
     * A commit that passed goes live: the folder holds exactly the commit (nothing uncommitted),
     * on the deploy branch, not live yet, and no student is working.
     *
     * @param  array{tree: string, commit: string|null, source: string}  $code
     * @return array{action: string, message: string, changed: bool}
     */
    protected function deployIfCommitted(array $code): array
    {
        if (! config('cicd.auto_deploy')) {
            return $this->note('passed', 'Lolos CI. Pasang dengan php artisan deploy (deploy otomatis dimatikan).');
        }

        $branch = $this->ci->branch();
        if ($branch !== config('cicd.deploy_branch')) {
            return $this->note('passed', 'Lolos CI. Hanya commit di branch '.config('cicd.deploy_branch').' yang dipasang otomatis (sekarang '.($branch ?? 'tanpa branch').').');
        }

        if ($code['commit'] === null || $this->ci->commit('HEAD')['tree'] !== $code['tree']) {
            return $this->note('passed', 'Lolos CI. Ada perubahan yang belum di-commit: dipasang otomatis setelah di-commit.');
        }

        if (($deployed = $this->deploy->latestFor($code['tree'])) !== null) {
            return $this->note('deployed', $deployed['status'] === 'passed'
                ? 'Lolos CI dan sudah terpasang.'
                : 'Deploy otomatis kode ini gagal ('.$deployed['id'].'). Lihat php artisan ci:status, lalu php artisan deploy.');
        }

        if (($working = $this->deploy->workingExams()) > 0) {
            return $this->note('exam', "Commit lolos CI. {$working} siswa sedang mengerjakan ujian: dipasang setelah ujian selesai.");
        }

        $result = $this->deploy->run(trigger: 'auto');
        $commit = substr((string) $code['commit'], 0, 7);

        if ($result['status'] === 'passed') {
            $this->notify('Terpasang otomatis', "Commit {$commit} lolos CI dan sudah dipasang di server.");

            return $this->note('deployed', "Commit {$commit} dipasang otomatis ({$result['id']}).", changed: true);
        }

        $failed = collect($result['steps'])->firstWhere('status', 'failed');
        $this->notify('Deploy otomatis gagal', ($failed['label'] ?? 'Deploy').': '.($failed['summary'] ?? ''));

        return $this->note('deploy-failed', "Deploy otomatis commit {$commit} gagal: ".($failed['summary'] ?? ''), changed: true);
    }

    /**
     * Keeps what this look found, for ci:status and Kesehatan Server.
     *
     * @return array{action: string, message: string, changed: bool}
     */
    protected function note(string $action, string $message, bool $changed = false): array
    {
        $state = $this->state();
        $changed = $changed || ($state['action'] ?? null) !== $action || ($state['message'] ?? null) !== $message;
        $this->saveState([...$state, 'action' => $action, 'message' => $message, 'checked_at' => now()->toIso8601String()]);

        return compact('action', 'message', 'changed');
    }

    /**
     * @param  array<string, mixed>  $state
     */
    protected function saveState(array $state): void
    {
        File::ensureDirectoryExists($this->ci->path());
        File::put($this->ci->path('watch.json.tmp'), (string) json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        rename($this->ci->path('watch.json.tmp'), $this->ci->path('watch.json'));
    }

    /**
     * A notification of macOS, on the screen of the server.
     */
    protected function notify(string $title, string $message): void
    {
        if (! config('cicd.notify')) {
            return;
        }

        $quote = fn (string $text): string => '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], mb_strimwidth($text, 0, 220, '…')).'"';

        rescue(fn () => Process::timeout(10)->run(['osascript', '-e', 'display notification '.$quote($message).' with title '.$quote('Falcon Forms · '.$title)]), report: false);
    }

    protected function quietSeconds(): int
    {
        return max(0, (int) config('cicd.quiet_seconds'));
    }

    protected function minutes(int $seconds): string
    {
        return $seconds >= 60 && $seconds % 60 === 0 ? ($seconds / 60).' menit' : "{$seconds} detik";
    }

    /**
     * The LaunchAgent: php artisan ci:watch every minute, gently (low priority), with the PATH of
     * the terminal it was installed from, so git, composer and npx are found.
     */
    protected function plist(): string
    {
        $string = fn (string $value): string => '<string>'.htmlspecialchars($value, ENT_XML1).'</string>';
        $log = storage_path('logs/ci_watch.log');

        return <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
            <!--
                Falcon Forms CI/CD otomatis: php artisan ci:watch tiap menit. Kode yang berhenti berubah
                dites CI lokal; commit yang lolos dipasang ke server bila tidak ada siswa ujian.
                Dipasang oleh php artisan ci:auto, dimatikan dengan opsi off-nya (lihat php artisan ci:auto -h).
                Tanpa dua tanda hubung berurutan di sini: XML tidak mengizinkannya di dalam komentar.
            -->
            <plist version="1.0">
            <dict>
                <key>Label</key>
                {$string(self::LABEL)}
                <key>ProgramArguments</key>
                <array>
                    {$string(PHP_BINARY)}
                    {$string(base_path('artisan'))}
                    <string>ci:watch</string>
                    <string>--no-interaction</string>
                </array>
                <key>WorkingDirectory</key>
                {$string(base_path())}
                <key>EnvironmentVariables</key>
                <dict>
                    <key>PATH</key>
                    {$string((string) getenv('PATH'))}
                </dict>
                <key>StartInterval</key>
                <integer>{$this->interval()}</integer>
                <key>RunAtLoad</key>
                <true/>
                <key>ProcessType</key>
                <string>Background</string>
                <key>Nice</key>
                <integer>10</integer>
                <key>LowPriorityIO</key>
                <true/>
                <key>StandardOutPath</key>
                {$string($log)}
                <key>StandardErrorPath</key>
                {$string($log)}
            </dict>
            </plist>

            XML;
    }

    protected function interval(): int
    {
        return self::INTERVAL;
    }
}
