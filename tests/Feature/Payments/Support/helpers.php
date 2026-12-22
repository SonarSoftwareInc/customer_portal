<?php

/*
 * Helpers shared by the tests in tests/Feature/Payments. Each test file loads
 * this with require_once, so a single file can still be run on its own.
 */

use Tests\Support\SonarApi;

const PAYMENTS_ACCOUNT = '/accounts/'.SonarApi::ACCOUNT_ID;
const PAYMENTS_PAGE = '/portal/billing/payment';

/**
 * The fake Sonar API has no card processor endpoint, and the payment page
 * cannot render without one. Serve one that accepts the given card brands.
 */
function paymentsCardProcessor(array $brands = ['visa' => true, 'mastercard' => true, 'amex' => false, 'discover' => false]): void
{
    sonar()->respondWith('GET', '/accounts/credit_card_processors/'.SonarApi::ACCOUNT_ID.'/enabled', [$brands]);
}

/** A bank account payment method, as Sonar lists it next to the default credit card (6001). */
function paymentsBankAccount(array $overrides = []): array
{
    return array_merge([
        'id' => 6002,
        'type' => 'echeck',
        'identifier' => '6789',
        'expiration_month' => null,
        'expiration_year' => null,
        'auto' => false,
        'name_on_account' => 'Ada Example',
    ], $overrides);
}

/** A credit card payment method, as Sonar lists it. */
function paymentsCard(array $overrides = []): array
{
    return array_merge([
        'id' => 6001,
        'type' => 'credit card',
        'identifier' => '4242',
        'expiration_month' => 12,
        'expiration_year' => 2099,
        'auto' => false,
        'name_on_account' => 'Ada Example',
    ], $overrides);
}

/** A payment the card processor declined, as Sonar reports it. */
function paymentsDeclined(): array
{
    return [
        'id' => 7001,
        'amount' => 54.99,
        'payment_method_id' => 6001,
        'type' => 'credit card',
        'response_message' => 'Do not honour',
        'transaction_id' => 'transaction-1',
        'success' => false,
        'reversed' => false,
        'reversed_at' => null,
        'date' => '2029-12-03 12:00:00',
    ];
}

/** What the payment form posts when the customer pays with a card they type in. */
function paymentsNewCardForm(array $overrides = []): array
{
    return array_merge([
        'payment_method' => 'new_card',
        'name' => 'Ada Example',
        'cc-number' => '4242 4242 4242 4242',
        'expirationDate' => '12 / 2099',
        'cvc' => '123',
        'line1' => '1 Main Street',
        'city' => 'Milwaukee',
        'state' => 'WI',
        'zip' => '53202',
        'country' => 'US',
        'amount' => '54.99',
        'payment_tracker_id' => 'tracker-abc',
    ], $overrides);
}

/** What the Stripe payment form posts when the customer pays with a card Stripe has tokenized. */
function paymentsTokenizedCardForm(array $overrides = []): array
{
    return array_merge([
        'payment_method' => 'new_card',
        'customerId' => 'cus_123',
        'token' => 'pm_456',
        'identifier' => '4242',
        'cardType' => 'visa',
        'name' => 'Ada Example',
        'expirationDate' => '12/2099',
        'line1' => '1 Main Street',
        'city' => 'Milwaukee',
        'state' => 'WI',
        'zip' => '53202',
        'country' => 'US',
        'amount' => '54.99',
        'payment_tracker_id' => 'tracker-abc',
    ], $overrides);
}

/**
 * The error messages the last response flashed to the session.
 *
 * @return list<string>
 */
function paymentsErrors(): array
{
    return session('errors')?->all() ?? [];
}

/**
 * Where the portal sends the customer after a payment: the billing page. Three
 * routes lead to it and Laravel picks the first one registered, so ask Laravel
 * rather than spelling a path out.
 */
function paymentsBillingPage(): string
{
    return action([App\Http\Controllers\BillingController::class, 'index']);
}
