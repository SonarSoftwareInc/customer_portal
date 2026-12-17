<?php

use App\Facades\Formatter;
use App\Services\FormattingService;
use App\UsernameLanguage;
use Illuminate\Support\Facades\Blade;
use Tests\Support\SonarApi;

beforeEach(function () {
    config([
        'app.timezone' => 'UTC',
        'customer_portal.currency_symbol' => '$',
        'customer_portal.decimal_separator' => '.',
        'customer_portal.thousands_separator' => ',',
    ]);
});

describe('datetime', function () {
    it('formats a date and time with the translated month name', function () {
        expect((new FormattingService)->datetime('2026-03-09 14:35:00'))
            ->toBe(trans('months.3', [], 'en').' 9, 2026 14:35');
    });

    it('reads the value in the application timezone unless told it is UTC', function () {
        config(['app.timezone' => 'America/Chicago']);

        expect((new FormattingService)->datetime('2026-03-01 23:45:00'))
            ->toBe(trans('months.3', [], 'en').' 1, 2026 23:45');
    });

    it('converts a UTC value to the application timezone when asked', function () {
        config(['app.timezone' => 'America/Chicago']);

        // 03:15 UTC on the 1st is 21:15 on the 28th in Chicago.
        expect((new FormattingService)->datetime('2026-03-01 03:15:00', true))
            ->toBe(trans('months.2', [], 'en').' 28, 2026 21:15');
    });

    it('pads the minutes to two digits', function () {
        expect((new FormattingService)->datetime('2026-03-09 14:05:00'))
            ->toBe(trans('months.3', [], 'en').' 9, 2026 14:05');
    });

    it('leaves the hour unpadded', function () {
        expect((new FormattingService)->datetime('2026-03-09 09:05:00'))
            ->toBe(trans('months.3', [], 'en').' 9, 2026 9:05');
    });
});

describe('date', function () {
    it('names the month in the language of the logged in customer', function () {
        UsernameLanguage::create(['username' => SonarApi::USERNAME, 'language' => 'fr']);
        session(customerSession());

        expect((new FormattingService)->date('2026-08-15'))
            ->toBe(trans('months.8', [], 'fr').' 15, 2026')
            ->not->toBe(trans('months.8', [], 'en').' 15, 2026');
    });

    it('does not shift a date that is already in the application timezone', function () {
        config(['app.timezone' => 'America/Chicago']);

        expect((new FormattingService)->date('2026-03-01 03:00:00'))
            ->toBe(trans('months.3', [], 'en').' 1, 2026');
    });
});

describe('currency', function () {
    it('rounds to two decimals', function (mixed $value, string $formatted) {
        expect((new FormattingService)->currency($value))->toBe($formatted);
    })->with([
        'zero' => [0, '$0.00'],
        'a whole number' => [5, '$5.00'],
        'rounding up' => [1.005 + 0.0001, '$1.01'],
        'rounding down' => [19.994, '$19.99'],
        'thousands' => [1000, '$1,000.00'],
        'a numeric string' => ['54.99', '$54.99'],
    ]);
});

describe('Formatter facade', function () {
    it('is the formatting service', function () {
        expect(Formatter::getFacadeRoot())->toBeInstanceOf(FormattingService::class)
            ->and(Formatter::currency(12.5))->toBe('$12.50');
    });

    it('shares one service instance', function () {
        expect(app('Sonar.FormattingService'))->toBe(app('Sonar.FormattingService'));
    });

    it('is available in views as Formatter', function () {
        expect(Blade::render('{{ Formatter::currency(3) }} on {{ Formatter::date("2026-01-02") }}'))
            ->toBe('$3.00 on '.trans('months.1', [], 'en').' 2, 2026');
    });
});
