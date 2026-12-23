<?php

use Tests\Feature\Payments\Support\FakeStripeClient;
use Tests\Support\SonarApi;

require_once __DIR__.'/Support/helpers.php';

/*
 * GET /portal/billing/payment: the page a customer pays their balance from.
 */

/**
 * The choices in the "payment method" select, as [value => type].
 */
function paymentsOfferedMethods(string $html): array
{
    preg_match_all('/<option value="([^"]+)" data-type="([^"]+)"/', $html, $matches);

    return array_combine($matches[1], $matches[2]);
}

beforeEach(function () {
    paymentsCardProcessor();
});

afterEach(function () {
    FakeStripeClient::uninstall();
});

it('shows the balance due and offers to pay exactly that amount', function () {
    $this->withSession(customerSession())
        ->get(PAYMENTS_PAGE)
        ->assertOk()
        ->assertSee('$54.99')
        ->assertSee('type="number" name="amount" id="amount" value="54.99"', false)
        ->assertSee('action="http://localhost/portal/billing/payment"', false);
});

it('formats the amount to pay with two decimals and no thousands separator', function () {
    sonar()->respondWith('GET', PAYMENTS_ACCOUNT.'/billing_details', [
        'balance_due' => 1234.5,
        'total_balance' => 1234.5,
        'available_funds' => 0,
        'next_bill_date' => null,
        'next_bill_amount' => 0,
        'next_recurring_charge_amount' => 0,
    ]);

    $this->withSession(customerSession())
        ->get(PAYMENTS_PAGE)
        ->assertOk()
        ->assertSee('$1,234.50')
        ->assertSee('type="number" name="amount" id="amount" value="1234.50"', false);
});

it('lists only the invoices that still have an amount due', function () {
    $this->withSession(customerSession())
        ->get(PAYMENTS_PAGE)
        ->assertOk()
        ->assertSee('/portal/billing/invoices/3001')
        ->assertDontSee('/portal/billing/invoices/3000');

    expect(sonar()->requestsTo('GET', PAYMENTS_ACCOUNT.'/invoices/outstanding'))->toHaveCount(1);
});

it('leaves the invoice table out when nothing is outstanding', function () {
    sonar()->respondWith('GET', PAYMENTS_ACCOUNT.'/invoices/outstanding', []);

    $this->withSession(customerSession())
        ->get(PAYMENTS_PAGE)
        ->assertOk()
        ->assertDontSee('id="toggleInvoices"', false);
});

it('gives every rendered form its own payment tracker id', function () {
    $trackerId = function (): string {
        $html = $this->withSession(customerSession())->get(PAYMENTS_PAGE)->assertOk()->getContent();
        preg_match('/name="payment_tracker_id" value="([^"]+)"/', $html, $match);

        return $match[1] ?? '';
    };

    $first = $trackerId();
    $second = $trackerId();

    expect($first)->not->toBe('')
        ->and($second)->not->toBe('')
        ->and($second)->not->toBe($first);
});

it('offers the payment methods the portal settings allow', function (array $settings, array $expected) {
    sonar()->respondWith('GET', PAYMENTS_ACCOUNT.'/payment_methods', [paymentsCard(), paymentsBankAccount()]);
    config($settings);

    $html = $this->withSession(customerSession())->get(PAYMENTS_PAGE)->assertOk()->getContent();

    expect(paymentsOfferedMethods($html))->toBe($expected);
})->with([
    'cards only (the default)' => [
        [],
        ['6001_credit_card' => 'credit_card', 'new_card' => 'new_card'],
    ],
    'cards and bank accounts' => [
        ['customer_portal.enable_bank_payments' => 1],
        ['6001_credit_card' => 'credit_card', '6002_bank_account' => 'bank_account', 'new_card' => 'new_card'],
    ],
    'cards and GoCardless mandates' => [
        ['customer_portal.enable_gocardless' => 1],
        ['6001_credit_card' => 'credit_card', '6002_bank_account' => 'bank_account', 'new_card' => 'new_card'],
    ],
    'bank accounts only' => [
        ['customer_portal.enable_credit_card_payments' => 0, 'customer_portal.enable_bank_payments' => 1],
        ['6002_bank_account' => 'bank_account'],
    ],
    'cards and PayPal' => [
        ['customer_portal.paypal_enabled' => true],
        ['6001_credit_card' => 'credit_card', 'paypal' => 'paypal', 'new_card' => 'new_card'],
    ],
    'PayPal only' => [
        ['customer_portal.enable_credit_card_payments' => 0, 'customer_portal.paypal_enabled' => true],
        ['paypal' => 'paypal'],
    ],
    'everything' => [
        ['customer_portal.enable_bank_payments' => 1, 'customer_portal.paypal_enabled' => true],
        [
            '6001_credit_card' => 'credit_card',
            '6002_bank_account' => 'bank_account',
            'paypal' => 'paypal',
            'new_card' => 'new_card',
        ],
    ],
]);

it('selects the first offered payment method', function () {
    $this->withSession(customerSession())
        ->get(PAYMENTS_PAGE)
        ->assertOk()
        ->assertSee('<option value="6001_credit_card" data-type="credit_card" selected>', false);
});

it('labels a saved card with its last digits and expiry, and a bank account with its last digits', function () {
    sonar()->respondWith('GET', PAYMENTS_ACCOUNT.'/payment_methods', [
        paymentsCard(['identifier' => '1111', 'expiration_month' => 3, 'expiration_year' => 2098]),
        paymentsBankAccount(['identifier' => '6789']),
    ]);
    config(['customer_portal.enable_bank_payments' => 1]);

    $this->withSession(customerSession())
        ->get(PAYMENTS_PAGE)
        ->assertOk()
        ->assertSee('Pay using card ending ****1111 (03 / 2098)')
        ->assertSee('Pay using bank account **6789');
});

it('does not offer a saved card that has expired', function () {
    sonar()->respondWith('GET', PAYMENTS_ACCOUNT.'/payment_methods', [
        paymentsCard(['id' => 6001, 'expiration_year' => 2099]),
        paymentsCard(['id' => 6003, 'identifier' => '0005', 'expiration_month' => 1, 'expiration_year' => 2020]),
    ]);

    $html = $this->withSession(customerSession())->get(PAYMENTS_PAGE)->assertOk()->getContent();

    expect(paymentsOfferedMethods($html))->toBe(['6001_credit_card' => 'credit_card', 'new_card' => 'new_card']);
});

it('still offers a new card when the customer has no saved payment method', function () {
    sonar()->respondWith('GET', PAYMENTS_ACCOUNT.'/payment_methods', []);

    $html = $this->withSession(customerSession())->get(PAYMENTS_PAGE)->assertOk()->getContent();

    expect(paymentsOfferedMethods($html))->toBe(['new_card' => 'new_card']);
});

it('sends the customer back with an explanation when there is no way to pay', function () {
    sonar()->respondWith('GET', PAYMENTS_ACCOUNT.'/payment_methods', [paymentsBankAccount()]);
    config(['customer_portal.enable_credit_card_payments' => 0]);

    $this->withSession(customerSession())
        ->from('/portal/billing')
        ->get(PAYMENTS_PAGE)
        ->assertRedirect('/portal/billing');

    expect(paymentsErrors())->toBe([__('errors.addAPaymentMethod')]);
});

it('shows the logos of the card brands the processor accepts', function () {
    paymentsCardProcessor(['visa' => true, 'mastercard' => false, 'amex' => true, 'discover' => false]);

    $this->withSession(customerSession())
        ->get(PAYMENTS_PAGE)
        ->assertOk()
        ->assertSee('creditcards/visa.svg')
        ->assertSee('creditcards/amex.svg')
        ->assertDontSee('creditcards/mastercard.svg')
        ->assertDontSee('creditcards/discover.svg');
});

it('shows no card logos when Sonar has no card processor enabled', function () {
    sonar()->respondWith('GET', '/accounts/credit_card_processors/1001/enabled', []);

    $this->withSession(customerSession())
        ->get(PAYMENTS_PAGE)
        ->assertOk()
        ->assertDontSee('creditcards/visa.svg');
});

it('still takes payments, without card logos, when Sonar cannot say which processor is enabled', function () {
    sonar()->failWith('GET', '/accounts/credit_card_processors/'.SonarApi::ACCOUNT_ID.'/enabled', 422, 'Internal detail');

    $this->withSession(customerSession())
        ->get(PAYMENTS_PAGE)
        ->assertOk()
        ->assertSee('id="paymentForm"', false)
        ->assertDontSee('/assets/svg/creditcards/', false)
        ->assertDontSee('Internal detail');
});

it('shows the policy links and contact details from the portal settings', function () {
    systemSetting([
        'isp_name' => 'Example Fibre',
        'company_address' => '1 Main Street, Milwaukee',
        'customer_service_contact_phone' => '555-0100',
        'customer_service_contact_email' => 'billing@example.com',
        'privacy_policy_link' => 'https://example.com/privacy',
        'return_refund_policy_link' => 'https://example.com/refunds',
        'terms_and_conditions_link' => 'https://example.com/terms',
        'transaction_currency' => 'CAD',
    ]);

    $this->withSession(customerSession())
        ->get(PAYMENTS_PAGE)
        ->assertOk()
        ->assertSee('Example Fibre:')
        ->assertSee('1 Main Street, Milwaukee')
        ->assertSee('href="tel:555-0100"', false)
        ->assertSee('href="mailto:billing@example.com"', false)
        ->assertSee('href="https://example.com/privacy"', false)
        ->assertSee('href="https://example.com/refunds"', false)
        ->assertSee('href="https://example.com/terms"', false)
        ->assertSee('(CAD)');
});

it('shows no policy or contact block when the portal settings have none', function () {
    systemSetting(['isp_name' => '']);

    $this->withSession(customerSession())
        ->get(PAYMENTS_PAGE)
        ->assertOk()
        ->assertSee('(USD)')
        ->assertDontSee('class="external"', false);
});

it('reuses the billing details it fetched for ten minutes', function () {
    $this->withSession(customerSession())->get(PAYMENTS_PAGE)->assertOk();
    $this->withSession(customerSession())->get(PAYMENTS_PAGE)->assertOk();

    expect(sonar()->requestsTo('GET', PAYMENTS_ACCOUNT.'/billing_details'))->toHaveCount(1)
        ->and(sonar()->requestsTo('GET', PAYMENTS_ACCOUNT.'/invoices/outstanding'))->toHaveCount(1)
        ->and(sonar()->requestsTo('GET', PAYMENTS_ACCOUNT.'/payment_methods'))->toHaveCount(1);

    $this->travel(11)->minutes();
    $this->withSession(customerSession())->get(PAYMENTS_PAGE)->assertOk();

    expect(sonar()->requestsTo('GET', PAYMENTS_ACCOUNT.'/billing_details'))->toHaveCount(2);
});

it('fails when Sonar cannot say what the customer owes', function () {
    sonar()->failWith('GET', PAYMENTS_ACCOUNT.'/billing_details');

    $this->withSession(customerSession())->get(PAYMENTS_PAGE)->assertStatus(500);
});

describe('with Stripe enabled', function () {
    beforeEach(function () {
        systemSetting([
            'stripe_enabled' => true,
            'stripe_public_api_key' => 'pk_test_public',
            'stripe_private_api_key' => 'sk_test_private',
        ]);
        refreshApplicationConfig();

        $this->stripe = FakeStripeClient::install()
            ->respondWith('POST', '/v1/customers', ['id' => 'cus_123', 'object' => 'customer'])
            ->respondWith('POST', '/v1/setup_intents', [
                'id' => 'seti_123',
                'object' => 'setup_intent',
                'client_secret' => 'seti_123_secret_abc',
            ]);
    });

    it('renders the Stripe card form with a fresh setup intent', function () {
        $this->withSession(customerSession())
            ->get(PAYMENTS_PAGE)
            ->assertOk()
            ->assertSee('data-secret="seti_123_secret_abc"', false)
            ->assertSee('data-key="pk_test_public"', false)
            ->assertSee('action="http://localhost/portal/billing/tokenized_payment"', false)
            ->assertSee('type="number" name="amount" id="amount" value="54.99"', false)
            ->assertDontSee('name="cc-number"', false)
            ->assertDontSee('sk_test_private');
    });

    it('creates the setup intent for a new Stripe customer using the private key', function () {
        $this->withSession(customerSession())->get(PAYMENTS_PAGE)->assertOk();

        $setupIntents = $this->stripe->requestsTo('POST', '/v1/setup_intents');

        expect($this->stripe->requestsTo('POST', '/v1/customers'))->toHaveCount(1)
            ->and($setupIntents)->toHaveCount(1)
            ->and($setupIntents[0]['params'])->toBe(['customer' => 'cus_123', 'allowed_payment_method_types' => ['card']])
            ->and($setupIntents[0]['headers'])->toContain('Authorization: Bearer sk_test_private');
    });

    it('tags the new Stripe customer with the portal account ID', function () {
        $this->withSession(customerSession())->get(PAYMENTS_PAGE)->assertOk();

        $customers = $this->stripe->requestsTo('POST', '/v1/customers');

        expect($customers)->toHaveCount(1)
            ->and($customers[0]['params'])->toBe(['metadata' => ['account_id' => SonarApi::ACCOUNT_ID]]);
    });

    it('offers the same payment methods as the plain card form', function () {
        $html = $this->withSession(customerSession())->get(PAYMENTS_PAGE)->assertOk()->getContent();

        expect(paymentsOfferedMethods($html))->toBe(['6001_credit_card' => 'credit_card', 'new_card' => 'new_card']);
    });

    it('does not talk to Stripe when there is no way to pay', function () {
        sonar()->respondWith('GET', PAYMENTS_ACCOUNT.'/payment_methods', []);
        config(['customer_portal.enable_credit_card_payments' => 0]);

        $this->withSession(customerSession())->from('/portal/billing')->get(PAYMENTS_PAGE)->assertRedirect('/portal/billing');

        expect($this->stripe->requests)->toBe([]);
    });
});

it('does not talk to Stripe when Stripe is disabled', function () {
    $stripe = FakeStripeClient::install();

    $this->withSession(customerSession())
        ->get(PAYMENTS_PAGE)
        ->assertOk()
        ->assertSee('name="cc-number"', false);

    expect($stripe->requests)->toBe([]);
});

it('redirects a guest to the login page', function () {
    $this->get(PAYMENTS_PAGE)->assertRedirect('/');

    expect(sonar()->requests())->toBe([]);
});

it('checks the length of the security code in the browser too', function () {
    $this->withSession(customerSession())
        ->get(PAYMENTS_PAGE)
        ->assertOk()
        ->assertSee('["DigitsBetween",["3","4"],'.json_encode(__('errors.invalidSecurityCode')).',false,"cvc"]', false);
});
