<?php

namespace App\Http\Middleware;

use App\Services\Installer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureInstallerIsOpen
{
    public function __construct(protected Installer $installer) {}

    /**
     * An installed server has no installer any more: its old address leads to the application.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        return $this->installer->isOpen() ? $next($request) : redirect('/');
    }
}
