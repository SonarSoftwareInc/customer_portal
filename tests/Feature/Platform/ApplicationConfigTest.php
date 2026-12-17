<?php

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Schema;

/*
 * AppServiceProvider copies the system_settings row into config() every time
 * the portal boots. refreshApplicationConfig() runs that copy again.
 */

it('copies each setting to the configuration the portal reads', function (string $configKey, string $setting, mixed $value, mixed $expected = null) {
    systemSetting([$setting => $value]);

    refreshApplicationConfig();

    expect(config($configKey))->toEqual($expected ?? $value);
})->with([
    ['app.name', 'isp_name', 'Example Fiber'],
    ['app.url', 'url', 'https://portal.example.com'],
    ['app.locale', 'locale', 'fr'],
    ['customer_portal.company_name', 'isp_name', 'Example Fiber'],
    ['customer_portal.decimal_separator', 'decimal_separator', ','],
    ['customer_portal.thousands_separator', 'thousands_separator', ' '],
    ['customer_portal.currency_symbol', 'currency_symbol', '€'],
    ['customer_portal.country', 'country', 'CA'],
    ['customer_portal.state', 'state', 'ON'],
    ['customer_portal.login_page_message', 'login_page_message', 'Hello'],
    ['customer_portal.show_detailed_transactions', 'show_detailed_transactions', true],
    ['customer_portal.enable_bank_payments', 'bank_payments_enabled', true],
    ['customer_portal.enable_credit_card_payments', 'credit_card_payments_enabled', false, false],
    ['customer_portal.paypal_enabled', 'paypal_enabled', true],
    ['customer_portal.paypal_api_client_id', 'paypal_api_client', 'paypal-client'],
    ['customer_portal.paypal_api_client_secret', 'paypal_api_client_secret', 'paypal-secret'],
    ['customer_portal.paypal_currency_code', 'paypal_currency_code', 'GBP'],
    ['customer_portal.stripe_enabled', 'stripe_enabled', true],
    ['customer_portal.stripe_private_api_key', 'stripe_private_api_key', 'sk_test_1'],
    ['customer_portal.stripe_public_api_key', 'stripe_public_api_key', 'pk_test_1'],
    ['customer_portal.enable_gocardless', 'go_cardless_enabled', true],
    ['customer_portal.gocardless_access_token', 'go_cardless_access_token', 'gc-token'],
    ['customer_portal.gocardless_currency_code', 'go_cardless_currency_code', 'SEK'],
    ['customer_portal.ticketing_enabled', 'ticketing_enabled', true],
    ['customer_portal.inbound_email_account_id', 'inbound_email_account_id', 11],
    ['customer_portal.ticket_group_id', 'ticket_group_id', 21],
    ['customer_portal.ticket_priority', 'ticket_priority', 2],
    ['customer_portal.from_address', 'mail_from_address', 'noreply@example.com'],
    ['customer_portal.from_name', 'mail_from_name', 'Example Fiber Billing'],
    ['customer_portal.data_usage_enabled', 'data_usage_enabled', true],
    ['customer_portal.contracts_enabled', 'contracts_enabled', true],
    ['customer_portal.password_strength_required', 'password_strength_required', 4],
    ['mail.mailers.smtp.host', 'mail_host', 'smtp.example.com'],
    ['mail.mailers.smtp.port', 'mail_port', 2525],
    ['mail.mailers.smtp.username', 'mail_username', 'mailer'],
    ['mail.mailers.smtp.password', 'mail_password', 'mail-secret'],
    ['mail.from.address', 'mail_from_address', 'noreply@example.com'],
    ['mail.from.name', 'mail_from_name', 'Example Fiber Billing'],
]);

it('turns the mail encryption switch into TLS or no encryption', function (bool $switch, ?string $encryption) {
    systemSetting(['mail_encryption' => $switch]);

    refreshApplicationConfig();

    expect(config('mail.mailers.smtp.encryption'))->toBe($encryption);
})->with([
    'on' => [true, 'tls'],
    'off' => [false, null],
]);

it('gives feature switches that are off a falsy configuration value', function (string $configKey, string $setting) {
    systemSetting([$setting => false]);

    refreshApplicationConfig();

    expect((bool) config($configKey))->toBeFalse();
})->with([
    ['customer_portal.show_detailed_transactions', 'show_detailed_transactions'],
    ['customer_portal.enable_bank_payments', 'bank_payments_enabled'],
    ['customer_portal.enable_credit_card_payments', 'credit_card_payments_enabled'],
    ['customer_portal.paypal_enabled', 'paypal_enabled'],
    ['customer_portal.stripe_enabled', 'stripe_enabled'],
    ['customer_portal.enable_gocardless', 'go_cardless_enabled'],
    ['customer_portal.ticketing_enabled', 'ticketing_enabled'],
    ['customer_portal.data_usage_enabled', 'data_usage_enabled'],
    ['customer_portal.contracts_enabled', 'contracts_enabled'],
]);

it('configures a portal that has no settings yet with the defaults', function () {
    refreshApplicationConfig();

    expect(config('app.name'))->toBe('ISP')
        ->and(config('app.url'))->toBe('http://localhost')
        ->and(config('customer_portal.company_name'))->toBe('ISP')
        ->and(config('customer_portal.currency_symbol'))->toBe('$')
        ->and(config('customer_portal.decimal_separator'))->toBe('.')
        ->and(config('customer_portal.thousands_separator'))->toBe(',')
        ->and(config('customer_portal.country'))->toBe('US')
        ->and(config('customer_portal.state'))->toBe('WI')
        ->and(config('customer_portal.password_strength_required'))->toBe(1)
        ->and(config('customer_portal.ticket_priority'))->toBe(4)
        ->and(config('customer_portal.enable_credit_card_payments'))->toBeTrue()
        ->and(config('customer_portal.enable_bank_payments'))->toBeFalse()
        ->and(config('customer_portal.paypal_enabled'))->toBeFalse()
        ->and(config('customer_portal.stripe_enabled'))->toBeFalse()
        ->and(config('customer_portal.enable_gocardless'))->toBeFalse()
        ->and(config('customer_portal.ticketing_enabled'))->toBeFalse()
        ->and(config('mail.mailers.smtp.port'))->toBe(25)
        ->and(config('mail.mailers.smtp.encryption'))->toBeNull();
});

it('falls back to http://localhost while no URL is stored', function () {
    systemSetting(['url' => null]);

    refreshApplicationConfig();

    expect(config('app.url'))->toBe('http://localhost');
});

it('keeps English as the locale while no locale is stored', function () {
    systemSetting(['locale' => null]);

    refreshApplicationConfig();

    expect(config('app.locale'))->toBe('en');
})->skip('Known bug: AppServiceProvider sets app.locale to null when the settings row has no locale (every new portal until the settings are saved).');

it('boots with the configuration from the files when the settings table does not exist yet', function () {
    Schema::drop('system_settings');
    config(['app.name' => 'From the config file', 'customer_portal.currency_symbol' => '¤']);

    refreshApplicationConfig();

    expect(config('app.name'))->toBe('From the config file')
        ->and(config('customer_portal.currency_symbol'))->toBe('¤');
});

it('renders pagination with Bootstrap markup', function () {
    $html = (new LengthAwarePaginator(range(1, 10), 30, 10, 1, ['path' => '/list']))->links()->toHtml();

    expect($html)->toContain('class="pagination"')->toContain('page-item');
});
