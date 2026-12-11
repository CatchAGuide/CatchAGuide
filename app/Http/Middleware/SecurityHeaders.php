<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds baseline browser security headers (clickjacking, MIME sniffing, referrer,
 * HSTS, CSP) to every response. Values live in config/security_headers.php.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! config('security_headers.enabled')) {
            return $response;
        }

        $headers = (array) config('security_headers.headers', []);
        $headers['Strict-Transport-Security'] = config('security_headers.hsts');

        $cspHeader = config('security_headers.csp_enforce')
            ? 'Content-Security-Policy'
            : 'Content-Security-Policy-Report-Only';
        $headers[$cspHeader] = config('security_headers.csp');

        foreach ($headers as $name => $value) {
            if (blank($value) || $response->headers->has($name)) {
                continue;
            }
            $response->headers->set($name, $value);
        }

        return $response;
    }
}
