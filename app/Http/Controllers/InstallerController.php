<?php

namespace App\Http\Controllers;

use App\Http\Requests\ConnectDatabaseRequest;
use App\Http\Requests\InstallRequest;
use App\Services\Installer;
use App\Services\ServerAddress;
use App\Support\ServerSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\MessageBag;
use Throwable;

/**
 * Pemasangan (/pasang): the pages a new server opens with. They work without a session, a database
 * or an application key, so nothing has to be set up before them.
 */
class InstallerController extends Controller
{
    public function __construct(
        protected Installer $installer,
        protected ServerAddress $address,
    ) {}

    /**
     * The first thing that is still missing: the setup code, a program, the database, the account.
     */
    public function show(Request $request): Response
    {
        try {
            $hasCode = $this->installer->isSetupCode($request->query('kode'));
        } catch (Throwable $exception) {
            return $this->page('requirements', $request, ['requirements' => $this->installer->requirements(), 'problem' => $exception->getMessage()], 503);
        }

        if (! $hasCode) {
            $isWrong = $request->filled('kode');

            return $this->page('code', $request, ['isWrong' => $isWrong], $isWrong ? 403 : 200);
        }

        $requirements = $this->installer->requirements();

        if (in_array(false, array_column($requirements, 'passed'), true)) {
            return $this->page('requirements', $request, ['requirements' => $requirements, 'problem' => null]);
        }

        return $this->installer->isDatabaseReady() ? $this->form($request) : $this->databaseForm($request);
    }

    public function connectDatabase(ConnectDatabaseRequest $request): RedirectResponse|Response
    {
        $validated = $request->validated();

        try {
            $this->installer->connectDatabase([
                'host' => $validated['host'],
                'port' => (int) $validated['port'],
                'database' => $validated['database'],
                'username' => $validated['username'],
                'password' => (string) ($validated['password'] ?? ''),
            ]);
        } catch (Throwable $exception) {
            return $this->databaseForm($request, new MessageBag(['connection' => $exception->getMessage()]), 422);
        }

        return redirect()->route('installer.show', ['kode' => $request->input('kode')]);
    }

    public function store(InstallRequest $request, ServerSettings $settings): Response
    {
        try {
            $admin = $this->installer->install($request->validated());
        } catch (Throwable $exception) {
            report($exception);

            return $this->form($request, new MessageBag(['install' => 'Pemasangan belum selesai: '.$exception->getMessage()]), 500);
        }

        return $this->page('done', $request, [
            'admin' => $admin,
            'lanUrls' => $this->address->lanUrls($request),
            'publicUrl' => $this->address->publicUrl(),
            'publicMode' => $settings->publicMode(),
            'tunnelTarget' => config('server.tunnel_target'),
        ]);
    }

    /**
     * The school, its admin and its address: everything the application itself has to know.
     */
    public function form(Request $request, ?MessageBag $errors = null, int $status = 200): Response
    {
        return $this->page('form', $request, [
            'errors' => $errors ?? new MessageBag,
            'lanUrls' => $this->address->lanUrls($request),
            'directProblem' => $this->address->directProblem(),
            'tunnelTarget' => config('server.tunnel_target'),
        ], $status);
    }

    public function databaseForm(Request $request, ?MessageBag $errors = null, int $status = 200): Response
    {
        return $this->page('database', $request, ['errors' => $errors ?? new MessageBag], $status);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function page(string $step, Request $request, array $data, int $status = 200): Response
    {
        return response()
            ->view("installer.{$step}", ['step' => $step, 'code' => (string) $request->input('kode'), ...$data], $status)
            // The setup code is in the address: it is not handed to another site, nor kept.
            ->withHeaders(['Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'no-store, private']);
    }
}
