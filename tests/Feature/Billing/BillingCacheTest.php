<?php

require_once __DIR__.'/helpers.php';

/*
 * What the billing pages keep from Sonar for ten minutes, per account, and
 * when they throw it away (the Cache::tags() calls in BillingController and
 * ListsPaymentMethods, and BillingController::clearBillingCache).
 */

const BILLING_CACHED_ENDPOINTS = [
    '/billing_details',
    '/invoices',
    '/transactions/debits',
    '/transactions/discounts',
    '/transactions/payments',
    '/payment_methods',
];

function billingCachedFetchCounts(int $accountId = 1001): array
{
    return array_map(fn (string $suffix) => billingFetchCount($suffix, $accountId), BILLING_CACHED_ENDPOINTS);
}

/** Make the fake Sonar API know a second account, with its own contact, balance and card. */
function billingServeSecondAccount(): array
{
    $accountId = 1002;
    $contactId = 2002;

    sonar()
        ->respondWith('GET', billingAccountPath('', $accountId), ['id' => $accountId, 'name' => 'Grace Other', 'company_id' => 1, 'account_status_id' => 1])
        ->respondWith('GET', billingAccountPath("/contacts/$contactId", $accountId), [
            'id' => $contactId,
            'name' => 'Grace Other',
            'role' => 'Account holder',
            'email_address' => 'grace@example.com',
            'phone_numbers' => ['mobile' => ['number' => '5555550101', 'extension' => null]],
        ])
        ->respondWith('GET', billingAccountPath('/billing_details', $accountId), billingDetailsPayload(['balance_due' => 777.77, 'total_balance' => 777.77, 'next_recurring_charge_amount' => 88.00]))
        ->respondWith('GET', billingAccountPath('/invoices', $accountId), [billingInvoicePayload(['id' => 8801, 'total_debits' => 777.77, 'remaining_due' => 777.77])])
        ->respondWith('GET', billingAccountPath('/transactions/debits', $accountId), [])
        ->respondWith('GET', billingAccountPath('/transactions/discounts', $accountId), [])
        ->respondWith('GET', billingAccountPath('/transactions/payments', $accountId), [])
        ->respondWith('GET', billingAccountPath('/payment_methods', $accountId), [billingCardMethodPayload(['id' => 8601, 'identifier' => '8888'])])
        ->respondWith('GET', billingAccountPath('/services', $accountId), [])
        ->respondWith('GET', billingAccountPath('/usage_based_billing_policy_details', $accountId), [
            'has_policy' => false,
            'policy_cap_in_gigabytes' => 0,
            'rollover_available_in_bytes' => 0,
            'purchased_top_off_total_in_bytes' => 0,
            'allow_user_to_purchase_capacity' => false,
        ])
        ->respondWith('GET', billingAccountPath('/data_usage_histories', $accountId), []);

    return customerSession([
        'account_id' => $accountId,
        'contact_id' => $contactId,
        'username' => 'grace.other',
        'contact_name' => 'Grace Other',
        'email_address' => 'grace@example.com',
    ]);
}

it('asks Sonar for the billing data once and reuses it on the next visit', function () {
    $this->withSession(customerSession())->get('/portal/billing')->assertOk()->assertSee('$54.99');
    expect(billingCachedFetchCounts())->toBe([1, 1, 1, 1, 1, 1]);

    // Sonar now reports something else, but the portal keeps showing what it has.
    sonar()->respondWith('GET', billingAccountPath('/billing_details'), billingDetailsPayload(['balance_due' => 1.23]));

    $this->withSession(customerSession())->get('/portal/billing')->assertOk()->assertSee('$54.99')->assertDontSee('$1.23');
    expect(billingCachedFetchCounts())->toBe([1, 1, 1, 1, 1, 1]);
});

it('reuses the usage policy and usage history as well', function () {
    $this->withSession(customerSession())->get('/portal/billing')->assertOk();
    $this->withSession(customerSession())->get('/portal/billing')->assertOk();

    expect(billingFetchCount('/usage_based_billing_policy_details'))->toBe(1)
        ->and(billingFetchCount('/data_usage_histories'))->toBe(1);
});

it('reuses the billing details and payment methods across the billing pages', function () {
    $this->withSession(customerSession())->get('/portal/billing')->assertOk();
    $this->withSession(customerSession())->get('/portal/billing/payment_methods/credit_card/create')->assertOk();
    $this->withSession(customerSession())->get('/portal/billing/invoices?page=2')->assertOk();

    expect(billingCachedFetchCounts())->toBe([1, 1, 1, 1, 1, 1]);
});

it('asks Sonar again once ten minutes have passed', function () {
    $this->withSession(customerSession())->get('/portal/billing')->assertOk();

    $this->travel(9)->minutes();
    $this->withSession(customerSession())->get('/portal/billing')->assertOk();
    expect(billingCachedFetchCounts())->toBe([1, 1, 1, 1, 1, 1]);

    $this->travel(2)->minutes();
    sonar()->respondWith('GET', billingAccountPath('/billing_details'), billingDetailsPayload(['balance_due' => 1.23]));
    $this->withSession(customerSession())->get('/portal/billing')->assertOk()->assertSee('$1.23');
    expect(billingCachedFetchCounts())->toBe([2, 2, 2, 2, 2, 2]);
});

it('keeps the usage history for an hour', function () {
    $this->withSession(customerSession())->get('/portal/billing')->assertOk();

    $this->travel(59)->minutes();
    $this->withSession(customerSession())->get('/portal/billing')->assertOk();
    expect(billingFetchCount('/data_usage_histories'))->toBe(1);

    $this->travel(2)->minutes();
    $this->withSession(customerSession())->get('/portal/billing')->assertOk();
    expect(billingFetchCount('/data_usage_histories'))->toBe(2);
});

it('never shows one account what it has kept for another', function () {
    $otherCustomer = billingServeSecondAccount();

    $this->withSession(customerSession())
        ->get('/portal/billing')
        ->assertOk()
        ->assertSee('Ada Example ( #1001 )')
        ->assertSee('$54.99')
        ->assertSee('/portal/billing/payment_methods/6001"', false);

    $this->flushSession();
    $this->withSession($otherCustomer)
        ->get('/portal/billing')
        ->assertOk()
        ->assertSee('Grace Other ( #1002 )')
        ->assertSee('$777.77')
        ->assertSee('/portal/billing/invoices/8801"', false)
        ->assertSee('/portal/billing/payment_methods/8601"', false)
        ->assertDontSee('$54.99')
        ->assertDontSee('/portal/billing/invoices/3001"', false)
        ->assertDontSee('/portal/billing/payment_methods/6001"', false);

    expect(billingCachedFetchCounts(1002))->toBe([1, 1, 1, 1, 1, 1]);
});

it('does not let one account delete or change the payment method of another', function (string $method) {
    $otherCustomer = billingServeSecondAccount();
    // Account 1001 visits first, so its card 6001 is what the portal has kept.
    $this->withSession(customerSession())->get('/portal/billing')->assertOk();
    $this->flushSession();

    $request = $this->withSession($otherCustomer)->from('/portal/billing');
    $response = $method === 'delete'
        ? $request->delete('/portal/billing/payment_methods/6001')
        : $request->patch('/portal/billing/payment_methods/6001/toggle_auto');

    $response->assertRedirect('/portal/billing')->assertSessionMissing('success');
    expect(billingFlashedErrors())
        ->toBe(['That payment method could not be found. Perhaps it was already deleted.'])
        ->and(array_filter(sonar()->requests(), fn (array $sent) => $sent['method'] !== 'GET'))->toBe([]);
})->with(['delete', 'toggle autopay']);

it('throws away everything it kept for the account after a change', function (Closure $change) {
    $this->withSession(customerSession())->get('/portal/billing')->assertOk();
    expect(billingCachedFetchCounts())->toBe([1, 1, 1, 1, 1, 1]);

    $change($this)->assertSessionHas('success');

    $this->withSession(customerSession())->get('/portal/billing')->assertOk();
    expect(billingCachedFetchCounts())->toBe([2, 2, 2, 2, 2, 2]);
})->with([
    'adding a card' => [function ($test) {
        sonar()->respondWith('POST', billingAccountPath('/payment_methods'), ['id' => 6002]);

        return $test->withSession(customerSession())->post('/portal/billing/payment_methods/card', billingCardForm());
    }],
    'adding a tokenized card' => [function ($test) {
        sonar()->respondWith('POST', billingAccountPath('/tokenized_payment_method'), ['id' => 6003]);

        return $test->withSession(customerSession())
            ->post('/portal/billing/payment_methods/tokenized_card', billingTokenizedCardForm());
    }],
    'adding a bank account' => [function ($test) {
        config(['customer_portal.enable_bank_payments' => true]);
        sonar()->respondWith('POST', billingAccountPath('/payment_methods'), ['id' => 6101]);

        return $test->withSession(customerSession())->post('/portal/billing/payment_methods/bank', billingBankForm());
    }],
    'deleting a payment method' => [function ($test) {
        sonar()->respondWith('DELETE', billingAccountPath('/payment_methods/6001'), ['success' => true]);

        return $test->withSession(customerSession())->delete('/portal/billing/payment_methods/6001');
    }],
    'toggling autopay' => [function ($test) {
        sonar()->respondWith('PATCH', billingAccountPath('/payment_methods/6001/toggle_auto'), ['success' => true]);

        return $test->withSession(customerSession())->patch('/portal/billing/payment_methods/6001/toggle_auto');
    }],
]);

it('keeps what it has for other accounts when one account changes something', function () {
    $otherCustomer = billingServeSecondAccount();
    $this->withSession($otherCustomer)->get('/portal/billing')->assertOk();
    $this->flushSession();
    $this->withSession(customerSession())->get('/portal/billing')->assertOk();

    sonar()->respondWith('DELETE', billingAccountPath('/payment_methods/6001'), ['success' => true]);
    $this->withSession(customerSession())->delete('/portal/billing/payment_methods/6001')->assertSessionHas('success');

    $this->flushSession();
    $this->withSession($otherCustomer)->get('/portal/billing')->assertOk();
    expect(billingCachedFetchCounts(1002))->toBe([1, 1, 1, 1, 1, 1]);
});

it('keeps what it has when a change is refused', function () {
    $this->withSession(customerSession())->get('/portal/billing')->assertOk();

    $this->withSession(customerSession())
        ->post('/portal/billing/payment_methods/card', billingCardForm(['cc-number' => '4242 4242 4242 4241']))
        ->assertSessionHasErrors();
    $this->withSession(customerSession())->delete('/portal/billing/payment_methods/6999')->assertSessionHasErrors();

    $this->withSession(customerSession())->get('/portal/billing')->assertOk();
    expect(billingCachedFetchCounts())->toBe([1, 1, 1, 1, 1, 1]);
});
