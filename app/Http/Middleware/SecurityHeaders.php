<?php

namespace App\Http\Middleware;

use App\Support\ServerSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    /**
     * What the browser is told on every page: no other website may show the application in a frame
     * (clickjacking) or change where its links lead, files are only what their type says, and only
     * the application itself may use the microphone (Voice answer).
     *
     * @var array<string, string>
     */
    protected const HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'SAMEORIGIN',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'microphone=(self), camera=(), geolocation=(), payment=(), usb=()',
        'Content-Security-Policy' => "base-uri 'self'; object-src 'none'; frame-ancestors 'self'",
    ];

    /**
     * Half a year: long enough to protect, short enough to change the domain's plans.
     */
    protected const HSTS = 'max-age=15552000';

    public function __construct(protected ServerSettings $settings) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach (self::HEADERS as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        // Only for the domain that is always HTTPS: never for an address of the school network.
        if ($request->isSecure() && $request->getHost() === $this->settings->publicDomain()) {
            $response->headers->set('Strict-Transport-Security', self::HSTS);
        }

        return $response;
    }
}
