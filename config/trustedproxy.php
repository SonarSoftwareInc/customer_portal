<?php

return [

    /*
     * Proxies allowed to set X-Forwarded-For, X-Forwarded-Proto and
     * X-Forwarded-Port. Leave TRUSTED_PROXIES unset when clients connect to
     * the portal directly: forwarded headers are then ignored, so a client
     * cannot choose the IP address the throttles count against.
     *
     * Behind a load balancer, reverse proxy or tunnel, set it to a
     * comma-separated list of the proxy addresses or CIDR ranges, or "*" to
     * trust whichever address connects to the portal, and only when nothing
     * but the proxy can reach the portal.
     */
    'proxies' => env('TRUSTED_PROXIES'),

];
