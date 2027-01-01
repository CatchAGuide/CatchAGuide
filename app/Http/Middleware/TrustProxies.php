<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;
use Illuminate\Http\Request;

class TrustProxies extends Middleware
{
    /**
     * The trusted proxies for this application. Read from `cag.trusted_proxies`
     * (env TRUSTED_PROXIES) in proxies(); this property stays the fallback.
     *
     * @var array<int, string>|string|null
     */
    protected $proxies;

    /**
     * The headers that should be used to detect proxies.
     *
     * @var int
     */
    protected $headers =
        Request::HEADER_X_FORWARDED_FOR |
        Request::HEADER_X_FORWARDED_HOST |
        Request::HEADER_X_FORWARDED_PORT |
        Request::HEADER_X_FORWARDED_PROTO |
        Request::HEADER_X_FORWARDED_AWS_ELB;

    /**
     * Only proxies listed in TRUSTED_PROXIES may set X-Forwarded-* headers. With none
     * listed, $request->ip() is the connecting address and visitors can't spoof it to
     * dodge the IP-based throttles (CVE-2026-142635 class of bug).
     *
     * @return array<int, string>|string|null
     */
    protected function proxies()
    {
        if (static::$alwaysTrustProxies) {
            return static::$alwaysTrustProxies;
        }

        return config('cag.trusted_proxies') ?: $this->proxies;
    }
}
