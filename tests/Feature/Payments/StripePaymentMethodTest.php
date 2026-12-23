<?php

use Tests\Feature\Payments\Support\FakeStripeClient;

require_once __DIR__.'/Support/helpers.php';

/*
 * GET /portal/billing/stripe/{id}: the Stripe payment form asks the portal for
 * the details (brand, last digits, expiry) of the card Stripe just tokenized.
 * The card form creates a Stripe customer for its setup intent; the portal
 * only describes payment methods attached to that customer.
 */

const PAYMENTS_STRIPE_REFERRER = '/portal/billing/payment';

beforeEach(function () {
    systemSetting([
        'stripe_enabled' => true,
        'stripe_public_api_key' => 'pk_test_public',
        'stripe_private_api_key' => 'sk_test_private',
    ]);
    refreshApplicationConfig();
    paymentsCardProcessor();

    $this->stripe = FakeStripeClient::install()
        ->respondWith('POST', '/v1/customers', ['id' => 'cus_123', 'object' => 'customer'])
        ->respondWith('POST', '/v1/setup_intents', [
            'id' => 'seti_123',
            'object' => 'setup_intent',
            'client_secret' => 'seti_123_secret_abc',
        ]);
});

afterEach(function () {
    FakeStripeClient::uninstall();
});

/** Open the Stripe card form, which creates the Stripe customer cus_123 for this session. */
function paymentsOpenStripeCardForm($test): void
{
    $test->withSession(customerSession())->get(PAYMENTS_PAGE)->assertOk();
}

/** A PaymentMethod as Stripe returns it, with more than the card form needs. */
function paymentsStripePaymentMethod(array $overrides = []): array
{
    return array_merge([
        'id' => 'pm_456',
        'object' => 'payment_method',
        'customer' => 'cus_123',
        'type' => 'card',
        'created' => 1700000000,
        'livemode' => false,
        'metadata' => ['note' => 'synthetic'],
        'billing_details' => [
            'name' => 'Ada Example',
            'email' => 'ada@example.com',
            'phone' => '+15555550100',
            'address' => ['line1' => '1 Main Street', 'city' => 'Milwaukee', 'state' => 'WI', 'postal_code' => '53202', 'country' => 'US'],
        ],
        'card' => [
            'brand' => 'visa',
            'last4' => '4242',
            'exp_month' => 12,
            'exp_year' => 2099,
            'fingerprint' => 'fp_synthetic',
            'funding' => 'credit',
            'country' => 'US',
        ],
    ], $overrides);
}

it('returns only the card details the payment form uses', function () {
    $this->stripe->respondWith('GET', '/v1/payment_methods/pm_456', paymentsStripePaymentMethod());
    paymentsOpenStripeCardForm($this);

    $this->get('/portal/billing/stripe/pm_456')
        ->assertOk()
        ->assertExactJson([
            'id' => 'pm_456',
            'customer' => 'cus_123',
            'card' => ['brand' => 'visa', 'last4' => '4242', 'exp_month' => 12, 'exp_year' => 2099],
            'billing_details' => ['address' => ['postal_code' => '53202']],
        ]);
});

it('returns an empty postal code when Stripe has no billing address for the card', function () {
    $this->stripe->respondWith('GET', '/v1/payment_methods/pm_456', paymentsStripePaymentMethod(['billing_details' => null]));
    paymentsOpenStripeCardForm($this);

    $this->get('/portal/billing/stripe/pm_456')
        ->assertOk()
        ->assertExactJson([
            'id' => 'pm_456',
            'customer' => 'cus_123',
            'card' => ['brand' => 'visa', 'last4' => '4242', 'exp_month' => 12, 'exp_year' => 2099],
            'billing_details' => ['address' => ['postal_code' => null]],
        ]);
});

it('asks Stripe with the private API key from the portal settings', function () {
    $this->stripe->respondWith('GET', '/v1/payment_methods/pm_456', paymentsStripePaymentMethod());
    paymentsOpenStripeCardForm($this);

    $this->get('/portal/billing/stripe/pm_456')->assertOk();

    $lookups = $this->stripe->requestsTo('GET', '/v1/payment_methods/pm_456');

    expect($lookups)->toHaveCount(1)
        ->and($lookups[0]['headers'])->toContain('Authorization: Bearer sk_test_private');
});

it('still describes the card from a card form opened before a second one in another tab', function () {
    $this->stripe->respondWith('GET', '/v1/payment_methods/pm_456', paymentsStripePaymentMethod());
    paymentsOpenStripeCardForm($this);
    $this->stripe->respondWith('POST', '/v1/customers', ['id' => 'cus_second_tab', 'object' => 'customer']);
    paymentsOpenStripeCardForm($this);

    $this->get('/portal/billing/stripe/pm_456')
        ->assertOk()
        ->assertJsonPath('customer', 'cus_123');
});

it('returns 404 for a payment method attached to a different Stripe customer', function () {
    $this->stripe->respondWith('GET', '/v1/payment_methods/pm_789', paymentsStripePaymentMethod([
        'id' => 'pm_789',
        'customer' => 'cus_other',
    ]));
    paymentsOpenStripeCardForm($this);

    $this->get('/portal/billing/stripe/pm_789')->assertNotFound();
});

it('returns 404 for a payment method attached to no Stripe customer', function () {
    $this->stripe->respondWith('GET', '/v1/payment_methods/pm_456', paymentsStripePaymentMethod(['customer' => null]));
    paymentsOpenStripeCardForm($this);

    $this->get('/portal/billing/stripe/pm_456')->assertNotFound();
});

it('returns 404 without asking Stripe when the card form was never opened', function () {
    $this->stripe->respondWith('GET', '/v1/payment_methods/pm_456', paymentsStripePaymentMethod(['customer' => null]));

    $this->withSession(customerSession())->get('/portal/billing/stripe/pm_456')->assertNotFound();

    expect($this->stripe->requests)->toBe([]);
});

it('returns 404 when another account signs in after the card form was opened', function () {
    $this->stripe->respondWith('GET', '/v1/payment_methods/pm_456', paymentsStripePaymentMethod());
    paymentsOpenStripeCardForm($this);

    $this->withSession(otherCustomerSession(['account_id' => 2002]))
        ->get('/portal/billing/stripe/pm_456')
        ->assertNotFound();
});

it('returns 404 without asking Stripe when Stripe is disabled', function () {
    $this->stripe->respondWith('GET', '/v1/payment_methods/pm_456', paymentsStripePaymentMethod());
    paymentsOpenStripeCardForm($this);
    systemSetting(['stripe_enabled' => false]);
    refreshApplicationConfig();
    $this->stripe->requests = [];

    $this->get('/portal/billing/stripe/pm_456')->assertNotFound();

    expect($this->stripe->requests)->toBe([]);
});

it('sends the customer back with an error when Stripe does not know the payment method', function () {
    paymentsOpenStripeCardForm($this);

    $this->from(PAYMENTS_STRIPE_REFERRER)
        ->get('/portal/billing/stripe/pm_unknown')
        ->assertRedirect(PAYMENTS_STRIPE_REFERRER);

    expect(session('errors')->all())->toBe([__('errors.stripePaymentMethodNotFound')]);
});

it('sends the customer back with an error when Stripe rejects the API key', function () {
    $this->stripe->respondWith('GET', '/v1/payment_methods/pm_456', [
        'error' => ['type' => 'invalid_request_error', 'message' => 'Invalid API Key provided'],
    ], 401);
    paymentsOpenStripeCardForm($this);

    $this->from(PAYMENTS_STRIPE_REFERRER)
        ->get('/portal/billing/stripe/pm_456')
        ->assertRedirect(PAYMENTS_STRIPE_REFERRER);

    expect(session('errors')->all())->toBe([__('errors.stripePaymentMethodNotFound')]);
});

it('redirects a guest to the login page without asking Stripe', function () {
    $this->get('/portal/billing/stripe/pm_456')->assertRedirect('/');

    expect($this->stripe->requests)->toBe([]);
});
