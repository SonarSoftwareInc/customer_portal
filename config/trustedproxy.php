<?php

return [

    /*
     * Whether the portal restricts which proxies may set forwarded headers.
     *
     * Off (the default, so existing portals keep working unchanged): the
     * portal trusts whichever address connects to it, as if TRUSTED_PROXIES
     * were "*", and also accepts X-Forwarded-Host. On a portal that clients
     * can reach directly, a client can then choose the IP address the
     * throttles count against.
     *
     * On: only the proxies listed in TRUSTED_PROXIES below are trusted, and
     * X-Forwarded-Host is ignored.
     */
    'enabled' => filter_var(env('TRUSTED_PROXIES_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

    /*
     * Used only when TRUSTED_PROXIES_ENABLED is true.
     *
     * Proxies allowed to set X-Forwarded-For, X-Forwarded-Proto and
     * X-Forwarded-Port. Leave TRUSTED_PROXIES unset when clients connect to
     * the portal directly: forwarded headers are then ignored, so a client
     * cannot choose the IP address the throttles count against.
     *
     * Behind a load balancer, reverse proxy or tunnel, set it to a
     * comma-separated list of the proxy addresses or CIDR ranges, or "*" to
     * trust whichever address connects to the portal, and only when nothing
     * but the proxy can reach the portal.
     *
     * Must not be null: Laravel applies its own defaults to a null list.
     */
    'proxies' => env('TRUSTED_PROXIES') ?? '',

];
