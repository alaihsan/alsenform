<?php

namespace App\Http\Middleware;

use App\Services\Installer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectToInstaller
{
    public function __construct(protected Installer $installer) {}

    /**
     * A new server opens the installer whatever address is typed. Before the session starts: that
     * needs the database the installer has yet to connect.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('pasang', 'pasang/*', 'up', 'alamat-server/*') || ! $this->installer->isOpen()) {
            return $next($request);
        }

        return $request->expectsJson()
            ? response()->json(['message' => 'Server ini belum dipasang.'], 503)
            : redirect()->route('installer.show');
    }
}
