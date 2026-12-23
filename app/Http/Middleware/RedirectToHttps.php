<?php

namespace App\Http\Middleware;

use App\Support\ServerSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectToHttps
{
    public function __construct(protected ServerSettings $settings) {}

    /**
     * The public domain is always opened over HTTPS; the addresses of the school network stay on
     * http, where no certificate exists for them.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $isPlainVisit = ! $request->isSecure()
            && $request->getHost() === $this->settings->publicDomain()
            && ! $request->is('up', 'alamat-server/*')
            && ! $this->cameOverHttps($request);

        return $isPlainVisit
            ? redirect()->away('https://'.$request->getHost().$request->getRequestUri(), 307)
            : $next($request);
    }

    /**
     * A tunnel or proxy that is not trusted (it runs on another computer) still says that the
     * visitor uses HTTPS: sending them to HTTPS again would never end.
     */
    protected function cameOverHttps(Request $request): bool
    {
        return strtolower((string) $request->headers->get('X-Forwarded-Proto')) === 'https'
            || str_contains((string) $request->headers->get('CF-Visitor'), '"https"');
    }
}
