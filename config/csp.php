<?php

use App\Services\Csp\Policies\SonarCustomerPortalPolicy;
use Spatie\Csp\Nonce\RandomString;

return [

    /*
     * The presets that make up the Content-Security-Policy header. A preset is
     * any class that implements `Spatie\Csp\Preset`.
     */
    'presets' => [
        SonarCustomerPortalPolicy::class,
    ],

    /*
     * Additional directives for the policy, on top of the presets.
     */
    'directives' => [
        //
    ],

    /*
     * Presets and directives for a report-only policy, which browsers report
     * violations of without enforcing it.
     */
    'report_only_presets' => [
        //
    ],

    'report_only_directives' => [
        //
    ],

    /*
     * All violations against the policy will be reported to this url.
     * A great service you could use for this is https://report-uri.com/
     */
    'report_uri' => env('CSP_REPORT_URI', ''),

    /*
     * A separate report url for the report-only policy. When empty, it uses
     * `report_uri` above.
     */
    'report_only_uri' => env('CSP_REPORT_ONLY_URI', ''),

    /*
     * The name of the reporting endpoint violations are sent to, for each
     * policy. The endpoint itself is defined in `reporting_endpoints`.
     */
    'report_to' => env('CSP_REPORT_TO', ''),

    'report_only_to' => env('CSP_REPORT_ONLY_TO', ''),

    /*
     * The endpoints of the `Reporting-Endpoints` header, as name => url.
     */
    'reporting_endpoints' => [
        //
    ],

    /*
     * Headers will only be added if this setting is set to true.
     */
    'enabled' => env('CSP_ENABLED', true),

    /*
     * Whether headers are added while Vite is hot reloading. The portal does
     * not use Vite.
     */
    'enabled_while_hot_reloading' => env('CSP_ENABLED_WHILE_HOT_RELOADING', false),

    /*
     * The class responsible for generating the nonces used in inline tags and headers.
     */
    'nonce_generator' => RandomString::class,

    /*
     * Set to false to leave nonces out of the policy.
     */
    'nonce_enabled' => env('CSP_NONCE_ENABLED', true),
];
