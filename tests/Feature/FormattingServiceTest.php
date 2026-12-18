<?php

use App\Services\FormattingService;

beforeEach(function () {
    config([
        'app.timezone' => 'UTC',
        'customer_portal.currency_symbol' => '$',
        'customer_portal.decimal_separator' => '.',
        'customer_portal.thousands_separator' => ',',
    ]);
});

it('formats currency with the configured symbol and separators', function () {
    expect((new FormattingService)->currency(1234567.891))->toBe('$1,234,567.89');
});

it('honours non-US separators', function () {
    config([
        'customer_portal.currency_symbol' => '€',
        'customer_portal.decimal_separator' => ',',
        'customer_portal.thousands_separator' => '.',
    ]);

    expect((new FormattingService)->currency(1234.5))->toBe('€1.234,50');
});

it('formats a date with the translated month name', function () {
    expect((new FormattingService)->date('2026-03-09'))
        ->toBe(trans('months.3', [], 'en').' 9, 2026');
});

it('converts a UTC date to the application timezone when asked', function () {
    config(['app.timezone' => 'America/Chicago']);

    // 03:00 UTC on the 1st is still the evening of the 28th in Chicago.
    expect((new FormattingService)->date('2026-03-01 03:00:00', true))
        ->toBe(trans('months.2', [], 'en').' 28, 2026');
});
