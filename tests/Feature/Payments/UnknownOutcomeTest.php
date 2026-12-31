<?php

use App\Billing\GoCardless;
use App\GoCardlessToken;
use App\Http\Controllers\DataUsageController;

require_once __DIR__.'/Support/helpers.php';

/*
 * A payment, top off or new payment method that Sonar may or may not have processed: it answered with a server error,
 * or its answer was lost. The portal must not call that a failure, because a customer who tries again can be charged
 * twice. (Refusals, which are final, are in the test file of each form.)
 */

const UNKNOWN_SAVED_PAYMENT = PAYMENTS_ACCOUNT.'/transactions/payments';
const UNKNOWN_METHODS = PAYMENTS_ACCOUNT.'/payment_methods';
const UNKNOWN_TOKENIZED_METHOD = PAYMENTS_ACCOUNT.'/tokenized_payment_method';
const UNKNOWN_BILLING_DETAILS = PAYMENTS_ACCOUNT.'/billing_details';
const UNKNOWN_POLICY = PAYMENTS_ACCOUNT.'/usage_based_billing_policy_details';
const UNKNOWN_TOP_OFF = PAYMENTS_ACCOUNT.'/top_off';

function unknownPayWithSavedCard()
{
    return test()->withSession(customerSession())
        ->from(PAYMENTS_PAGE)
        ->post(PAYMENTS_PAGE, ['payment_method' => '6001_credit_card', 'amount' => '54.99']);
}

function unknownBuyTopOff()
{
    return test()->withSession(customerSession())
        ->from('/portal/data_usage/top_off')
        ->post('/portal/data_usage/add_top_off', ['quantity' => 1]);
}

function unknownUsagePolicy(int $purchasedGigabytes): array
{
    return [
        'has_policy' => true,
        'policy_cap_in_gigabytes' => 100,
        'rollover_available_in_bytes' => 0,
        'purchased_top_off_total_in_bytes' => $purchasedGigabytes * 1000 ** 3,
        'allow_user_to_purchase_capacity' => true,
        'overage_units_in_gigabytes' => 10,
        'overage_cost' => 5,
    ];
}

function unknownBillingDetails(float $balance): array
{
    return [
        'balance_due' => $balance,
        'total_balance' => $balance,
        'available_funds' => 0,
        'next_bill_date' => '2030-01-01',
        'next_bill_amount' => 54.99,
        'next_recurring_charge_amount' => 54.99,
    ];
}

dataset('unknown answers', [
    'an error from Sonar' => [fn (string $path) => sonar()->failWith('POST', $path, 500, 'Internal detail')],
    'an error from a proxy' => [fn (string $path) => sonar()->loseAnswersFrom('POST', $path, 504)],
    'a success that cannot be read' => [fn (string $path) => sonar()->loseAnswersFrom('POST', $path, 200)],
]);

describe('a payment', function () {
    it('asks the customer to check before paying again', function (string $url, array $form, string $path, Closure $answer) {
        sonar()->respondWith('POST', UNKNOWN_METHODS, ['id' => 6100])
            ->respondWith('POST', UNKNOWN_TOKENIZED_METHOD, ['id' => 6100]);
        $answer($path);

        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post($url, $form)
            ->assertRedirect(paymentsBillingPage())
            ->assertSessionMissing('success');

        expect(paymentsErrors())->toBe([__('errors.paymentOutcomeUnknown')])
            ->and(sonar()->requestsTo('POST', $path))->toHaveCount(1)
            ->and(session()->getOldInput())->toBe([]);
    })->with([
        'saved method' => [PAYMENTS_PAGE, ['payment_method' => '6001_credit_card', 'amount' => '54.99'], UNKNOWN_SAVED_PAYMENT],
        'new card' => [PAYMENTS_PAGE, paymentsNewCardForm(), PAYMENTS_ACCOUNT.'/transactions/one_time_credit_card_payment'],
        'new card, while saving it' => [PAYMENTS_PAGE, paymentsNewCardForm(['makeAuto' => '1']), UNKNOWN_METHODS],
        'new card, after saving it' => [PAYMENTS_PAGE, paymentsNewCardForm(['makeAuto' => '1']), UNKNOWN_SAVED_PAYMENT],
        'saved method, Stripe form' => ['/portal/billing/tokenized_payment', ['payment_method' => '6001_credit_card', 'amount' => '54.99'], UNKNOWN_SAVED_PAYMENT],
        'Stripe card' => ['/portal/billing/tokenized_payment', paymentsTokenizedCardForm(), PAYMENTS_ACCOUNT.'/transactions/one_time_tokenized_credit_card_payment'],
        'Stripe card, while saving it' => ['/portal/billing/tokenized_payment', paymentsTokenizedCardForm(['makeAuto' => '1']), UNKNOWN_TOKENIZED_METHOD],
        'Stripe card, after saving it' => ['/portal/billing/tokenized_payment', paymentsTokenizedCardForm(['makeAuto' => '1']), UNKNOWN_SAVED_PAYMENT],
    ])->with('unknown answers');

    it('shows the warning with the current balance on the billing page', function () {
        $this->withSession(customerSession())->get('/portal/billing')->assertOk();
        sonar()->loseAnswersFrom('POST', UNKNOWN_SAVED_PAYMENT)
            ->respondWith('GET', UNKNOWN_BILLING_DETAILS, unknownBillingDetails(12.34));

        $this->followingRedirects();
        unknownPayWithSavedCard()->assertOk()->assertSee(__('errors.paymentOutcomeUnknown'))->assertSee('12.34');
    });

    it('shows a payment that arrives after the customer first checked', function () {
        sonar()->loseAnswersFrom('POST', UNKNOWN_SAVED_PAYMENT)
            ->respondWith('GET', UNKNOWN_BILLING_DETAILS, unknownBillingDetails(54.99));
        unknownPayWithSavedCard();
        $this->get('/portal/billing')->assertOk()->assertDontSee('12.34');

        sonar()->respondWith('GET', UNKNOWN_BILLING_DETAILS, unknownBillingDetails(12.34));

        $this->get('/portal/billing')->assertOk()->assertSee('12.34');
    });

    it('caches billing data again after a while', function () {
        sonar()->loseAnswersFrom('POST', UNKNOWN_SAVED_PAYMENT);
        unknownPayWithSavedCard();
        $this->travel(16)->minutes();

        $this->get('/portal/billing')->assertOk();
        $this->get('/portal/billing')->assertOk();

        expect(sonar()->requestsTo('GET', UNKNOWN_BILLING_DETAILS))->toHaveCount(1);
    });
});

describe('when Sonar is still down after the payment', function () {
    it('keeps the warning on the login page', function () {
        $contact = PAYMENTS_ACCOUNT.'/contacts/2001';
        sonar()->loseAnswersFrom('POST', UNKNOWN_SAVED_PAYMENT);
        unknownPayWithSavedCard()->assertRedirect(paymentsBillingPage());
        sonar()->loseAnswersFrom('GET', $contact);

        $this->followingRedirects()->get('/portal/billing')
            ->assertOk()
            ->assertSee('name="password"', false)
            ->assertSee(__('errors.paymentOutcomeUnknown'))
            ->assertDontSee(__('errors.unexpectedError'));
    });

    it('keeps the warning on the error page', function () {
        sonar()->loseAnswersFrom('POST', UNKNOWN_SAVED_PAYMENT)->loseAnswersFrom('GET', UNKNOWN_BILLING_DETAILS);
        unknownPayWithSavedCard();
        config(['app.debug' => false]);

        $this->get('/portal/billing')->assertStatus(500)
            ->assertSee(__('errors.paymentOutcomeUnknown'))
            ->assertDontSee(__('errors.unexpectedError'));
    });
});

describe('a new payment method', function () {
    it('asks the customer to check before adding it again', function (string $url, array $form, string $path, Closure $answer) {
        config(['customer_portal.enable_bank_payments' => true]);
        $this->withSession(customerSession())->get('/portal/billing')->assertOk();
        $answer($path);

        $this->withSession(customerSession())
            ->from('/portal/billing/payment_methods/credit_card/create')
            ->post($url, $form)
            ->assertRedirect(paymentsBillingPage())
            ->assertSessionMissing('success');
        expect(paymentsErrors())->toBe([__('errors.paymentMethodOutcomeUnknown')])
            ->and(session()->getOldInput())->toBe([]);

        sonar()->respondWith('GET', UNKNOWN_METHODS, [paymentsCard(['identifier' => '9876'])]);
        $this->get('/portal/billing')->assertOk()->assertSee('9876');
    })->with([
        'card' => ['/portal/billing/payment_methods/card', paymentsNewCardForm(), UNKNOWN_METHODS],
        'Stripe card' => ['/portal/billing/payment_methods/tokenized_card', paymentsTokenizedCardForm(), UNKNOWN_TOKENIZED_METHOD],
        'bank account' => ['/portal/billing/payment_methods/bank', [
            'name' => 'Ada Example',
            'account_number' => '123456789012',
            'routing_number' => '021000021',
            'account_type' => 'checking',
            'line1' => '1 Main Street',
            'city' => 'Milwaukee',
            'state' => 'WI',
            'zip' => '53202',
            'country' => 'US',
        ], UNKNOWN_METHODS],
    ])->with('unknown answers');

    it('asks the same after setting up a direct debit', function (Closure $answer) {
        config(['customer_portal.gocardless_access_token' => 'token', 'customer_portal.gocardless_environment' => 'sandbox']);
        GoCardlessToken::create(['account_id' => 1001, 'token' => 'session', 'redirect_flow_id' => 'RE-ada']);
        $goCardless = new GoCardless();
        $client = Mockery::mock();
        $client->shouldReceive('redirectFlows->complete')->andReturn((object) [
            'links' => (object) ['mandate' => 'MD-1'],
            'confirmation_url' => 'https://pay.gocardless.test/done',
        ]);
        $client->shouldReceive('mandates->get')->andReturn((object) ['links' => (object) ['customer_bank_account' => 'BA-1']]);
        $client->shouldReceive('customerBankAccounts->get')->andReturn((object) ['account_number_ending' => '11']);
        (new ReflectionProperty($goCardless, 'client'))->setValue($goCardless, $client);
        $this->app->instance(GoCardless::class, $goCardless);
        $answer(UNKNOWN_TOKENIZED_METHOD);

        $this->withSession(customerSession())
            ->get('/portal/billing/debit_add_success?redirect_flow_id=RE-ada')
            ->assertRedirect(paymentsBillingPage());

        expect(paymentsErrors())->toBe([__('errors.paymentMethodOutcomeUnknown')])
            ->and(sonar()->requestsTo('POST', UNKNOWN_TOKENIZED_METHOD))->toHaveCount(1);
    })->with('unknown answers');
});

describe('a top off', function () {
    beforeEach(function () {
        systemSetting(['data_usage_enabled' => true]);
        refreshApplicationConfig();
        sonar()->respondWith('GET', UNKNOWN_POLICY, unknownUsagePolicy(0))
            ->respondWith('GET', PAYMENTS_ACCOUNT.'/data_usage_histories', [[
                'start_time' => '2030-02-01 00:00:00',
                'billable_in_bytes' => 40_000_000_000,
                'billable_out_bytes' => 0,
                'free_in_bytes' => 0,
                'free_out_bytes' => 0,
            ]]);
    });

    it('asks the customer to check before buying it again', function (Closure $answer) {
        $answer(UNKNOWN_TOP_OFF);

        unknownBuyTopOff()
            ->assertRedirect(action([DataUsageController::class, 'index']))
            ->assertSessionMissing('success');

        expect(paymentsErrors())->toBe([__('errors.topOffOutcomeUnknown')])
            ->and(sonar()->requestsTo('POST', UNKNOWN_TOP_OFF))->toHaveCount(1);
    })->with('unknown answers');

    it('shows capacity that arrives after the customer first checked', function () {
        sonar()->loseAnswersFrom('POST', UNKNOWN_TOP_OFF);
        unknownBuyTopOff();
        $this->get('/portal/data_usage')->assertOk()->assertSee(__('errors.topOffOutcomeUnknown'))->assertSee('100GB');

        sonar()->respondWith('GET', UNKNOWN_POLICY, unknownUsagePolicy(10));

        $this->get('/portal/data_usage')->assertOk()->assertSee('110GB');
    });

    it('fetches fresh billing data, which the charge may have changed', function () {
        $this->withSession(customerSession())->get('/portal/billing')->assertOk();
        sonar()->loseAnswersFrom('POST', UNKNOWN_TOP_OFF);
        unknownBuyTopOff();
        $this->get('/portal/billing')->assertOk();

        expect(sonar()->requestsTo('GET', UNKNOWN_BILLING_DETAILS))->toHaveCount(2);
    });
});
