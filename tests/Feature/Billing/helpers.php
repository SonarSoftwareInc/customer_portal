<?php

/*
 * Helpers shared by the tests in tests/Feature/Billing. Each of those files
 * requires this one, so a single file can still be run on its own.
 */

use Tests\Support\SonarApi;

/** A path under the logged in customer's account in the Sonar API, e.g. billingAccountPath('/invoices'). */
function billingAccountPath(string $suffix = '', int $accountId = SonarApi::ACCOUNT_ID): string
{
    return '/accounts/'.$accountId.$suffix;
}

/** The messages the last response flashed with withErrors(). */
function billingFlashedErrors(): array
{
    return session('errors')?->all() ?? [];
}

function billingDetailsPayload(array $overrides = []): array
{
    return array_merge([
        'balance_due' => 54.99,
        'total_balance' => 54.99,
        'available_funds' => 0,
        'next_bill_date' => '2030-01-01',
        'next_bill_amount' => 54.99,
        'next_recurring_charge_amount' => 54.99,
    ], $overrides);
}

function billingInvoicePayload(array $overrides = []): array
{
    return array_merge([
        'id' => 3001,
        'date' => '2029-12-01',
        'due_date' => '2099-01-01',
        'total_debits' => 54.99,
        'remaining_due' => 54.99,
        'child_remaining_due' => 0,
        'void' => 0,
    ], $overrides);
}

function billingCardMethodPayload(array $overrides = []): array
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

function billingBankMethodPayload(array $overrides = []): array
{
    return array_merge([
        'id' => 6100,
        'type' => 'echeck',
        'identifier' => '6789',
        'auto' => false,
        'name_on_account' => 'Ada Example',
    ], $overrides);
}

/** What the "add a credit card" form posts. */
function billingCardForm(array $overrides = []): array
{
    return array_merge([
        'cc-number' => '4242 4242 4242 4242',
        'name' => 'Ada Example',
        'expirationDate' => '12/2099',
        'cvc' => '123',
        'line1' => '1 Main Street',
        'city' => 'Milwaukee',
        'state' => 'WI',
        'zip' => '53202',
        'country' => 'US',
    ], $overrides);
}

/** What the Stripe "add a credit card" form posts. */
function billingTokenizedCardForm(array $overrides = []): array
{
    return array_merge([
        'customerId' => 'cus_test_123',
        'token' => 'pm_test_456',
        'identifier' => '4242',
        'expirationDate' => '12/2099',
        'cardType' => 'visa',
        'name' => 'Ada Example',
        'line1' => '1 Main Street',
        'city' => 'Milwaukee',
        'state' => 'WI',
        'zip' => '53202',
        'country' => 'US',
    ], $overrides);
}

/** What the "add a bank account" form posts for a US account. */
function billingBankForm(array $overrides = []): array
{
    return array_merge([
        'name' => 'Ada Example',
        'account_number' => '123456789012',
        'routing_number' => '021000021',
        'account_type' => 'checking',
        'line1' => '1 Main Street',
        'city' => 'Milwaukee',
        'state' => 'WI',
        'zip' => '53202',
        'country' => 'US',
    ], $overrides);
}

/** What the "add a bank account" form posts for a Canadian account. */
function billingCanadianBankForm(array $overrides = []): array
{
    return array_merge([
        'name' => 'Ada Example',
        'account_number' => '1234567',
        'institution_number' => '004',
        'transit_number' => '12345',
        'account_type' => 'checking',
        'line1' => '1 Main Street',
        'city' => 'Toronto',
        'state' => 'ON',
        'zip' => 'M5H 2N2',
        'country' => 'CA',
    ], $overrides);
}

/** How many times the portal has asked Sonar for something under the customer's account in this test. */
function billingFetchCount(string $suffix, int $accountId = SonarApi::ACCOUNT_ID): int
{
    return count(sonar()->requestsTo('GET', billingAccountPath($suffix, $accountId)));
}
