<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;
use Illuminate\Http\Request;

class TrustProxies extends Middleware
{
    /**
     * The trusted proxies for this application.
     *
     * Left null: see proxies() below.
     *
     * @var array<int, string>|string|null
     */
    protected $proxies;

    /**
     * The headers that should be used to detect proxies.
     *
     * X-Forwarded-Host is added by getTrustedHeaderNames() only while
     * TRUSTED_PROXIES_ENABLED is off.
     *
     * @var int
     */
    protected $headers =
        Request::HEADER_X_FORWARDED_FOR |
        Request::HEADER_X_FORWARDED_PORT |
        Request::HEADER_X_FORWARDED_PROTO;

    /**
     * With TRUSTED_PROXIES_ENABLED on, return null so the list comes from
     * config('trustedproxy.proxies'), which is set with TRUSTED_PROXIES in
     * .env. With it off, trust whichever address connects to the portal.
     *
     * @return array<int, string>|string|null
     */
    protected function proxies()
    {
        return config('trustedproxy.enabled') ? null : '*';
    }

    /**
     * With TRUSTED_PROXIES_ENABLED on, X-Forwarded-Host is not trusted, so a
     * request cannot change the host the portal uses for redirects. With it
     * off, it is still accepted, as it was before the setting existed.
     *
     * @return int
     */
    protected function getTrustedHeaderNames()
    {
        return config('trustedproxy.enabled')
            ? $this->headers
            : $this->headers | Request::HEADER_X_FORWARDED_HOST;
    }
}
