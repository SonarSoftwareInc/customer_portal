<?php

use App\Http\Controllers\BillingController;

require_once __DIR__.'/helpers.php';

/*
 * Adding a bank account (BillingController::storeBank and CreateBankAccountRequest),
 * including the Canadian institution + transit number format.
 */

function billingPostBank(array $form)
{
    return test()->withSession(customerSession())
        ->from('/portal/billing/payment_methods/bank/create')
        ->post('/portal/billing/payment_methods/bank', $form);
}

function billingBankAccountsSentToSonar(): array
{
    return sonar()->requestsTo('POST', billingAccountPath('/payment_methods'));
}

beforeEach(function () {
    config(['customer_portal.enable_bank_payments' => true]);
    sonar()->respondWith('POST', billingAccountPath('/payment_methods'), ['id' => 6101]);
});

it('adds the bank account to the account in Sonar', function () {
    billingPostBank(billingBankForm())
        ->assertRedirect(action([BillingController::class, 'index']))
        ->assertSessionHas('success', 'Bank account added successfully.');

    $sent = billingBankAccountsSentToSonar();
    expect($sent)->toHaveCount(1)
        ->and($sent[0]['body'])->toBe([
            'type' => 'bank account',
            'account_number' => '123456789012',
            'routing_number' => '021000021',
            'name_on_account' => 'Ada Example',
            'account_type' => 'checking',
            'auto' => false,
            'line1' => '1 Main Street',
            'city' => 'Milwaukee',
            'state' => 'WI',
            'zip' => '53202',
            'country' => 'US',
        ]);
});

it('adds a savings account saved for autopay', function () {
    billingPostBank(billingBankForm(['account_type' => 'savings', 'auto' => '1']))->assertSessionHas('success');

    expect(billingBankAccountsSentToSonar()[0]['body'])
        ->toMatchArray(['account_type' => 'savings', 'auto' => true]);
});

it('rejects a form that fails validation', function (array $overrides, string $field) {
    billingPostBank(billingBankForm($overrides))
        ->assertRedirect('/portal/billing/payment_methods/bank/create')
        ->assertSessionHasErrors($field)
        ->assertSessionMissing('success');

    expect(billingBankAccountsSentToSonar())->toBe([]);
})->with([
    'no name' => [['name' => ''], 'name'],
    'name longer than 255 characters' => [['name' => str_repeat('a', 256)], 'name'],
    'no account number' => [['account_number' => ''], 'account_number'],
    'account number that is not a number' => [['account_number' => '12AB34'], 'account_number'],
    'no account type' => [['account_type' => ''], 'account_type'],
    'unknown account type' => [['account_type' => 'investment'], 'account_type'],
    'no routing number' => [['routing_number' => ''], 'routing_number'],
    'routing number that is not a number' => [['routing_number' => '02100002A'], 'routing_number'],
    'routing number of 8 digits' => [['routing_number' => '02100002'], 'routing_number'],
    'routing number of 10 digits' => [['routing_number' => '0210000210'], 'routing_number'],
    'no country' => [['country' => ''], 'country'],
    'no address' => [['line1' => ''], 'line1'],
    'no city' => [['city' => ''], 'city'],
    'state that is not text' => [['state' => ['WI']], 'state'],
    'no zip' => [['zip' => ''], 'zip'],
]);

it('does not accept Canadian institution and transit numbers for an account outside Canada', function () {
    billingPostBank(billingBankForm([
        'routing_number' => '',
        'institution_number' => '004',
        'transit_number' => '12345',
    ]))->assertSessionHasErrors('routing_number');

    expect(billingBankAccountsSentToSonar())->toBe([]);
});

describe('Canadian accounts', function () {
    it('builds the routing number from a zero, the institution number and the transit number', function () {
        billingPostBank(billingCanadianBankForm(['institution_number' => '004', 'transit_number' => '12345']))
            ->assertRedirect(action([BillingController::class, 'index']))
            ->assertSessionHas('success', 'Bank account added successfully.');

        expect(billingBankAccountsSentToSonar()[0]['body'])->toMatchArray([
            'type' => 'bank account',
            'routing_number' => '000412345',
            'account_number' => '1234567',
            'country' => 'CA',
            'state' => 'ON',
        ]);
    });

    it('keeps the leading zeros of the institution and transit numbers', function () {
        billingPostBank(billingCanadianBankForm(['institution_number' => '001', 'transit_number' => '00012']))
            ->assertSessionHas('success');

        expect(billingBankAccountsSentToSonar()[0]['body']['routing_number'])->toBe('000100012');
    });

    it('uses a nine digit routing number as it is, for a US bank account held from Canada', function () {
        billingPostBank(billingCanadianBankForm([
            'routing_number' => '021000021',
            'institution_number' => '',
            'transit_number' => '',
        ]))->assertSessionHas('success');

        expect(billingBankAccountsSentToSonar()[0]['body']['routing_number'])->toBe('021000021');
    });

    it('prefers a routing number over institution and transit numbers when both are given', function () {
        billingPostBank(billingCanadianBankForm([
            'routing_number' => '021000021',
            'institution_number' => '004',
            'transit_number' => '12345',
        ]))->assertSessionHas('success');

        expect(billingBankAccountsSentToSonar()[0]['body']['routing_number'])->toBe('021000021');
    });

    it('rejects a form that fails validation', function (array $overrides, string $field, string $message) {
        billingPostBank(billingCanadianBankForm($overrides))
            ->assertRedirect('/portal/billing/payment_methods/bank/create')
            ->assertSessionHasErrors([$field => $message])
            ->assertSessionMissing('success');

        expect(billingBankAccountsSentToSonar())->toBe([]);
    })->with([
        'no institution number' => [
            ['institution_number' => ''],
            'institution_number',
            'The institution number is required for Canadian bank accounts.',
        ],
        'institution number that is not a number' => [
            ['institution_number' => '0A4'],
            'institution_number',
            'The institution number must be numeric.',
        ],
        'institution number of 2 digits' => [
            ['institution_number' => '04'],
            'institution_number',
            'The institution number must be exactly 3 digits.',
        ],
        'institution number of 4 digits' => [
            ['institution_number' => '0004'],
            'institution_number',
            'The institution number must be exactly 3 digits.',
        ],
        'no transit number' => [
            ['transit_number' => ''],
            'transit_number',
            'The transit/branch number is required for Canadian bank accounts.',
        ],
        'transit number that is not a number' => [
            ['transit_number' => '1234X'],
            'transit_number',
            'The transit/branch number must be numeric.',
        ],
        'transit number of 4 digits' => [
            ['transit_number' => '1234'],
            'transit_number',
            'The transit/branch number must be exactly 5 digits.',
        ],
        'transit number of 6 digits' => [
            ['transit_number' => '123456'],
            'transit_number',
            'The transit/branch number must be exactly 5 digits.',
        ],
    ]);

    it('rejects a routing number that is not nine digits even with valid institution and transit numbers', function (string $routingNumber) {
        billingPostBank(billingCanadianBankForm(['routing_number' => $routingNumber]))
            ->assertRedirect('/portal/billing/payment_methods/bank/create')
            ->assertSessionHasErrors('routing_number');

        expect(billingBankAccountsSentToSonar())->toBe([]);
    })->with(['12345', '1234567890', 'abcdefghi']);
});

it('goes back with an error when Sonar refuses the bank account', function () {
    sonar()->failWith('POST', billingAccountPath('/payment_methods'), 422, 'The routing number is unknown.');

    billingPostBank(billingBankForm())
        ->assertRedirect('/portal/billing/payment_methods/bank/create')
        ->assertSessionMissing('success')
        ->assertSessionHasInput('name', 'Ada Example');

    expect(billingFlashedErrors())
        ->toBe(['Failed to add bank account. Please check the information and try again.']);
});

dataset('bank forms', [
    'US account' => [billingBankForm()],
    'Canadian account' => [billingCanadianBankForm(['routing_number_canadian' => '000412345'])],
]);

function billingAssertBankNumbersNotSentBack($response): void
{
    $response->assertRedirect('/portal/billing/payment_methods/bank/create')
        ->assertSessionHasInput('name', 'Ada Example')
        ->assertSessionMissing('_old_input.account_number')
        ->assertSessionMissing('_old_input.routing_number')
        ->assertSessionMissing('_old_input.routing_number_canadian')
        ->assertSessionMissing('_old_input.institution_number')
        ->assertSessionMissing('_old_input.transit_number');
}

it('does not send the account and routing numbers back to the form when Sonar refuses the bank account', function (array $form) {
    sonar()->failWith('POST', billingAccountPath('/payment_methods'), 422, 'The routing number is unknown.');

    billingAssertBankNumbersNotSentBack(billingPostBank($form));
})->with('bank forms');

it('does not send the account and routing numbers back to the form when bank payments are turned off', function (array $form) {
    config(['customer_portal.enable_bank_payments' => false]);

    billingAssertBankNumbersNotSentBack(billingPostBank($form));

    expect(billingBankAccountsSentToSonar())->toBe([]);
})->with('bank forms');

it('refuses to add a bank account when bank payments are turned off', function (array $settings) {
    config(['customer_portal.enable_bank_payments' => false]);
    config($settings);

    billingPostBank(billingBankForm())
        ->assertRedirect('/portal/billing/payment_methods/bank/create')
        ->assertSessionMissing('success');

    expect(billingFlashedErrors())
        ->toBe(['Failed to add bank account. Please check the information and try again.'])
        ->and(billingBankAccountsSentToSonar())->toBe([]);
})->with([
    'bank payments off' => [[]],
    'only GoCardless on' => [['customer_portal.enable_gocardless' => true]],
]);

it('does not let a guest add a bank account', function () {
    $this->post('/portal/billing/payment_methods/bank', billingBankForm())->assertRedirect('/');

    expect(sonar()->requests())->toBe([]);
});

it('shows the new bank account on the dashboard straight away', function () {
    $this->withSession(customerSession())->get('/portal/billing')->assertOk()->assertDontSee('****6789');

    billingPostBank(billingBankForm())->assertSessionHas('success');
    sonar()->respondWith('GET', billingAccountPath('/payment_methods'), [
        billingCardMethodPayload(),
        billingBankMethodPayload(['id' => 6101, 'identifier' => '6789']),
    ]);

    $this->withSession(customerSession())->get('/portal/billing')->assertOk()->assertSee('****6789');
});
