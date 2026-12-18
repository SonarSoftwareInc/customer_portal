<?php

use Tests\Feature\Payments\Support\FakeStripeClient;

/*
 * GET /portal/billing/stripe/{id}: the Stripe payment form asks the portal for
 * the details (brand, last digits, expiry) of the card Stripe just tokenized.
 */

const PAYMENTS_STRIPE_REFERRER = '/portal/billing/payment';

beforeEach(function () {
    config(['customer_portal.stripe_private_api_key' => 'sk_test_private']);

    $this->stripe = FakeStripeClient::install();
});

afterEach(function () {
    FakeStripeClient::uninstall();
});

it('returns the Stripe payment method as JSON', function () {
    $this->stripe->respondWith('GET', '/v1/payment_methods/pm_456', [
        'id' => 'pm_456',
        'object' => 'payment_method',
        'customer' => 'cus_123',
        'card' => ['brand' => 'visa', 'last4' => '4242', 'exp_month' => 12, 'exp_year' => 2099],
    ]);

    $this->withSession(customerSession())
        ->get('/portal/billing/stripe/pm_456')
        ->assertOk()
        ->assertJson([
            'id' => 'pm_456',
            'customer' => 'cus_123',
            'card' => ['brand' => 'visa', 'last4' => '4242', 'exp_month' => 12, 'exp_year' => 2099],
        ]);
});

it('asks Stripe with the private API key from the portal settings', function () {
    $this->stripe->respondWith('GET', '/v1/payment_methods/pm_456', ['id' => 'pm_456', 'object' => 'payment_method']);

    $this->withSession(customerSession())->get('/portal/billing/stripe/pm_456')->assertOk();

    expect($this->stripe->requests)->toHaveCount(1)
        ->and($this->stripe->requests[0]['headers'])->toContain('Authorization: Bearer sk_test_private');
});

it('sends the customer back with an error when Stripe does not know the payment method', function () {
    $this->withSession(customerSession())
        ->from(PAYMENTS_STRIPE_REFERRER)
        ->get('/portal/billing/stripe/pm_unknown')
        ->assertRedirect(PAYMENTS_STRIPE_REFERRER);

    expect(session('errors')->all())->toBe([__('errors.stripePaymentMethodNotFound')]);
});

it('sends the customer back with an error when Stripe rejects the API key', function () {
    $this->stripe->respondWith('GET', '/v1/payment_methods/pm_456', [
        'error' => ['type' => 'invalid_request_error', 'message' => 'Invalid API Key provided'],
    ], 401);

    $this->withSession(customerSession())
        ->from(PAYMENTS_STRIPE_REFERRER)
        ->get('/portal/billing/stripe/pm_456')
        ->assertRedirect(PAYMENTS_STRIPE_REFERRER);

    expect(session('errors')->all())->toBe([__('errors.stripePaymentMethodNotFound')]);
});

it('redirects a guest to the login page without asking Stripe', function () {
    $this->get('/portal/billing/stripe/pm_456')->assertRedirect('/');

    expect($this->stripe->requests)->toBe([]);
});
