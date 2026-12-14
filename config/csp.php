<?php

use App\Services\Csp\Policies\SonarCustomerPortalPolicy;
use Spatie\Csp\Nonce\RandomString;

return [

    /*
     * Presets determine which CSP headers will be set.
     */
    'presets' => [
        SonarCustomerPortalPolicy::class,
    ],

    /*
     * Additional directives, on top of the presets.
     */
    'directives' => [
        //
    ],

    /*
     * These presets and directives are put in report-only mode. Useful for trying out
     * a change to the policy without breaking anything.
     */
    'report_only_presets' => [
        //
    ],

    'report_only_directives' => [
        //
    ],

    /*
     * All violations against a policy will be reported to this url.
     */
    'report_uri' => env('CSP_REPORT_URI', ''),

    'report_only_uri' => env('CSP_REPORT_ONLY_URI', ''),

    /*
     * Headers will only be added if this setting is set to true.
     */
    'enabled' => env('CSP_ENABLED', true),

    'enabled_while_hot_reloading' => env('CSP_ENABLED_WHILE_HOT_RELOADING', false),

    /*
     * The class responsible for generating the nonces used in inline tags and headers.
     */
    'nonce_generator' => RandomString::class,

    'nonce_enabled' => env('CSP_NONCE_ENABLED', true),
];
