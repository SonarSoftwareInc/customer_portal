<?php

require_once __DIR__.'/helpers.php';

/*
 * The "add a credit card" and "add a bank account" pages
 * (BillingController::createPaymentMethod).
 *
 * With Stripe or GoCardless turned on these pages call those services, which
 * the controller builds itself, so those branches are not tested here.
 */

it('shows the credit card form with the next bill', function () {
    sonar()->respondWith('GET', billingAccountPath('/billing_details'), billingDetailsPayload([
        'next_bill_date' => '2031-03-09',
        'next_recurring_charge_amount' => 71.25,
    ]));

    $this->withSession(customerSession())
        ->get('/portal/billing/payment_methods/credit_card/create')
        ->assertOk()
        ->assertViewIs('pages.billing.add_card')
        ->assertSee('action="http://localhost/portal/billing/payment_methods/card"', false)
        ->assertSee('name="cc-number"', false)
        ->assertSee('name="expirationDate"', false)
        ->assertSee('name="cvc"', false)
        ->assertSee('$71.25')
        ->assertSee('Mar 9, 2031')
        ->assertSee('(USD)');
});

it('shows the bank account form with the next bill', function () {
    sonar()->respondWith('GET', billingAccountPath('/billing_details'), billingDetailsPayload([
        'next_bill_date' => '2031-03-09',
        'next_recurring_charge_amount' => 71.25,
    ]));

    $this->withSession(customerSession())
        ->get('/portal/billing/payment_methods/bank/create')
        ->assertOk()
        ->assertViewIs('pages.billing.add_bank')
        ->assertSee('action="http://localhost/portal/billing/payment_methods/bank"', false)
        ->assertSee('name="account_number"', false)
        ->assertSee('name="routing_number"', false)
        ->assertSee('name="institution_number"', false)
        ->assertSee('name="transit_number"', false)
        ->assertSee('$71.25')
        ->assertSee('Mar 9, 2031');
});

it('shows the currency the portal is set up to charge in', function (string $type) {
    systemSetting(['transaction_currency' => 'CAD']);

    $this->withSession(customerSession())
        ->get("/portal/billing/payment_methods/$type/create")
        ->assertOk()
        ->assertSee('(CAD)');
})->with(['credit_card', 'bank']);

it('preselects the country and state the portal is set up for', function (string $type) {
    config(['customer_portal.country' => 'CA', 'customer_portal.state' => 'ON']);

    $this->withSession(customerSession())
        ->get("/portal/billing/payment_methods/$type/create")
        ->assertOk()
        ->assertSee('<option value="CA" selected="selected">', false)
        ->assertSee('<option value="ON" selected="selected">', false);
})->with(['credit_card', 'bank']);

it('says not available when there is no next bill amount', function (string $type) {
    sonar()->respondWith('GET', billingAccountPath('/billing_details'), billingDetailsPayload([
        'next_recurring_charge_amount' => null,
    ]));

    $this->withSession(customerSession())
        ->get("/portal/billing/payment_methods/$type/create")
        ->assertOk()
        ->assertSee('Not Available');
})->with(['credit_card', 'bank']);

it('goes back with an error for a payment method type it does not know', function () {
    $this->withSession(customerSession())
        ->from('/portal/billing')
        ->get('/portal/billing/payment_methods/bitcoin/create')
        ->assertRedirect('/portal/billing');

    expect(billingFlashedErrors())->toBe(['Invalid payment method type.']);
});

it('does not show the forms to a guest', function (string $type) {
    $this->get("/portal/billing/payment_methods/$type/create")->assertRedirect('/');
})->with(['credit_card', 'bank']);
