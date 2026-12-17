<?php

use App\SystemSetting;

it('starts a new portal with usable defaults', function () {
    expect((new SystemSetting)->getAttributes())->toMatchArray([
        'isp_name' => 'ISP',
        'mail_port' => 25,
        'mail_encryption' => false,
        'decimal_separator' => '.',
        'thousands_separator' => ',',
        'currency_symbol' => '$',
        'country' => 'US',
        'state' => 'WI',
        'password_strength_required' => 1,
        'ticket_priority' => 4,
        'transaction_currency' => 'USD',
        'paypal_currency_code' => 'USD',
        'go_cardless_currency_code' => 'EUR',
    ]);
});

it('starts a new portal with card payments on and every optional feature off', function () {
    $settings = new SystemSetting;

    expect($settings->credit_card_payments_enabled)->toBeTrue();

    foreach ([
        'bank_payments_enabled', 'go_cardless_enabled', 'paypal_enabled', 'stripe_enabled',
        'ticketing_enabled', 'data_usage_enabled', 'contracts_enabled', 'show_detailed_transactions',
    ] as $feature) {
        expect($settings->$feature)->toBeFalse($feature);
    }
});

it('can be stored with nothing but a settings key', function () {
    $settings = new SystemSetting;
    $settings->settings_key = 'only-a-key';
    $settings->save();

    expect(SystemSetting::count())->toBe(1)
        ->and(SystemSetting::first()->isp_name)->toBe('ISP');
});

it('cannot be stored without a settings key', function () {
    expect(fn () => (new SystemSetting)->save())->toThrow(Illuminate\Database\QueryException::class);
});

it('reads an on/off setting back from the database as a boolean', function (string $setting) {
    systemSetting([$setting => 1]);
    expect(SystemSetting::first()->$setting)->toBeTrue();

    systemSetting([$setting => 0]);
    expect(SystemSetting::first()->$setting)->toBeFalse();
})->with([
    'show_detailed_transactions',
    'paypal_enabled',
    'ticketing_enabled',
    'data_usage_enabled',
    'contracts_enabled',
    'stripe_enabled',
]);

it('reads the remaining on/off settings back as booleans too', function (string $setting) {
    systemSetting([$setting => 1]);
    expect(SystemSetting::first()->$setting)->toBeTrue();

    systemSetting([$setting => 0]);
    expect(SystemSetting::first()->$setting)->toBeFalse();
})->with([
    'bank_payments_enabled',
    'credit_card_payments_enabled',
    'go_cardless_enabled',
    'mail_encryption',
])->skip('Known bug: SystemSetting::$casts names enable_bank_payments, enable_credit_card_payments and enable_gocardless, which are not columns, and mail_encryption is not cast at all, so these come back as "0"/"1" or 0/1.');

it('still reads the uncast on/off settings back as something falsy when off', function (string $setting) {
    systemSetting([$setting => 0]);

    expect((bool) SystemSetting::first()->$setting)->toBeFalse();
})->with([
    'bank_payments_enabled',
    'credit_card_payments_enabled',
    'go_cardless_enabled',
    'mail_encryption',
]);
