<?php

/*
 * config/customer_portal.php supplies the values the portal uses until an
 * administrator saves the settings page. Each can be set from the environment.
 */

it('reads a default from its environment variable', function (string $variable, string $key, string $value) {
    $_ENV[$variable] = $value;

    try {
        $config = require config_path('customer_portal.php');
    } finally {
        unset($_ENV[$variable]);
    }

    expect($config[$key])->toBe($value);
})->with([
    'the decimal separator' => ['DECIMAL_SEPARATOR', 'decimal_separator', ','],
    'the thousands separator' => ['THOUSANDS_SEPARATOR', 'thousands_separator', '.'],
    'the currency symbol' => ['CURRENCY_SYMBOL', 'currency_symbol', '€'],
    'the company name' => ['ISP_NAME', 'company_name', 'Example Fibre'],
]);

it('falls back to US formatting when the environment says nothing', function () {
    $config = require config_path('customer_portal.php');

    expect($config['decimal_separator'])->toBe('.')
        ->and($config['thousands_separator'])->toBe(',')
        ->and($config['currency_symbol'])->toBe('$');
});
