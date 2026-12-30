<?php

require_once __DIR__.'/Support/helpers.php';

/*
 * POST /portal/billing/tokenized_payment: what the Stripe payment form posts.
 * The card itself went to Stripe from the browser; the portal only receives a
 * token, which it passes to Sonar.
 */

const PAYMENTS_TOKENIZED_URL = '/portal/billing/tokenized_payment';
const PAYMENTS_SONAR_TOKENIZED_PAYMENT = PAYMENTS_ACCOUNT.'/transactions/one_time_tokenized_credit_card_payment';
const PAYMENTS_SONAR_TOKENIZED_METHOD = PAYMENTS_ACCOUNT.'/tokenized_payment_method';
const PAYMENTS_SONAR_SAVED_METHOD_PAYMENT = PAYMENTS_ACCOUNT.'/transactions/payments';

/** The POST requests the portal sent to Sonar, i.e. everything that could move money or store a card. */
function paymentsTokenizedSonarWrites(): array
{
    return array_values(array_filter(sonar()->requests(), fn (array $request) => $request['method'] !== 'GET'));
}

describe('validation', function () {
    it('rejects an amount that is not a positive sum of money', function (mixed $amount) {
        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_TOKENIZED_URL, paymentsTokenizedCardForm(['amount' => $amount]))
            ->assertRedirect(PAYMENTS_PAGE)
            ->assertSessionHasErrors('amount');

        expect(paymentsTokenizedSonarWrites())->toBe([]);
    })->with([
        'missing' => [null],
        'empty' => [''],
        'not a number' => ['fifty'],
        'zero' => ['0'],
        'negative' => ['-54.99'],
        'less than a cent' => ['0.009'],
    ]);

    it('requires every card field when paying with a new card', function (string $field) {
        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_TOKENIZED_URL, paymentsTokenizedCardForm([$field => '']))
            ->assertRedirect(PAYMENTS_PAGE)
            ->assertSessionHasErrors($field);

        expect(paymentsTokenizedSonarWrites())->toBe([]);
    })->with(['customerId', 'token', 'identifier', 'name', 'expirationDate', 'line1', 'city', 'state', 'zip', 'country']);

    it('rejects a save-for-auto-pay flag that is not a boolean', function () {
        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_TOKENIZED_URL, paymentsTokenizedCardForm(['makeAuto' => 'yes']))
            ->assertRedirect(PAYMENTS_PAGE)
            ->assertSessionHasErrors('makeAuto');

        expect(paymentsTokenizedSonarWrites())->toBe([]);
    });

    it('redirects a guest to the login page without charging anything', function () {
        $this->post(PAYMENTS_TOKENIZED_URL, paymentsTokenizedCardForm())->assertRedirect('/');

        expect(sonar()->requests())->toBe([]);
    });
});

describe('with a new tokenized card', function () {
    it('charges the token once without storing it', function () {
        sonar()->respondWith('POST', PAYMENTS_SONAR_TOKENIZED_PAYMENT, ['success' => true]);

        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_TOKENIZED_URL, paymentsTokenizedCardForm(['amount' => '25.50']))
            ->assertRedirect(paymentsBillingPage())
            ->assertSessionHas('success', __('billing.paymentWasSuccessful'))
            ->assertSessionHasNoErrors();

        expect(paymentsTokenizedSonarWrites())->toHaveCount(1)
            ->and(sonar()->requestsTo('POST', PAYMENTS_SONAR_TOKENIZED_PAYMENT)[0]['body'])->toBe([
                'customer_profile_id' => 'cus_123',
                'credit_card_type' => 'VISA',
                'name_on_card' => 'Ada Example',
                'token' => 'pm_456',
                'expiration_month' => '12',
                'expiration_year' => '2099',
                'masked_number' => '4242',
                'line1' => '1 Main Street',
                'city' => 'Milwaukee',
                'state' => 'WI',
                'zip' => '53202',
                'country' => 'US',
                'amount' => '25.50',
                'payment_tracker_id' => 'tracker-abc',
                'email_payment_receipt' => true,
            ]);
    });

    it('saves the token for auto pay first and then charges the saved card when asked to', function () {
        sonar()->respondWith('POST', PAYMENTS_SONAR_TOKENIZED_METHOD, ['id' => 6100])
            ->respondWith('POST', PAYMENTS_SONAR_SAVED_METHOD_PAYMENT, ['success' => true]);

        $this->withSession(customerSession())
            ->post(PAYMENTS_TOKENIZED_URL, paymentsTokenizedCardForm(['amount' => '25.50', 'makeAuto' => '1']))
            ->assertRedirect(paymentsBillingPage())
            ->assertSessionHas('success', __('billing.paymentWasSuccessful'));

        $writes = paymentsTokenizedSonarWrites();

        expect(array_column($writes, 'path'))->toBe([PAYMENTS_SONAR_TOKENIZED_METHOD, PAYMENTS_SONAR_SAVED_METHOD_PAYMENT])
            ->and($writes[0]['body'])->toBe([
                'payment_processor_customer_profile_id' => 'cus_123',
                'token' => 'pm_456',
                'type' => 'credit card',
                'identifier' => '4242',
                'expiration_month' => '12',
                'expiration_year' => '2099',
                'auto' => true,
                'line1' => '1 Main Street',
                'city' => 'Milwaukee',
                'state' => 'WI',
                'zip' => '53202',
                'country' => 'US',
                'name_on_account' => 'Ada Example',
                'card_type' => 'visa',
            ])
            ->and($writes[1]['body'])->toBe([
                'payment_method_id' => 6100,
                'amount' => '25.50',
                'auto_apply' => true,
                'payment_tracker_id' => 'tracker-abc',
                'email_payment_receipt' => true,
            ]);
    });

    it('charges nothing when the token cannot be saved for auto pay', function () {
        sonar()->failWith('POST', PAYMENTS_SONAR_TOKENIZED_METHOD, 422, 'The card was declined');

        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_TOKENIZED_URL, paymentsTokenizedCardForm(['makeAuto' => '1']))
            ->assertRedirect(PAYMENTS_PAGE)
            ->assertSessionMissing('success')
            ->assertSessionHasErrors();

        expect(array_column(paymentsTokenizedSonarWrites(), 'path'))->toBe([PAYMENTS_SONAR_TOKENIZED_METHOD]);
    });

    it('reports a failure when the token was saved for auto pay but the charge failed', function () {
        sonar()->respondWith('POST', PAYMENTS_SONAR_TOKENIZED_METHOD, ['id' => 6100])
            ->failWith('POST', PAYMENTS_SONAR_SAVED_METHOD_PAYMENT, 422, 'Insufficient funds');

        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_TOKENIZED_URL, paymentsTokenizedCardForm(['makeAuto' => '1']))
            ->assertRedirect(PAYMENTS_PAGE)
            ->assertSessionMissing('success')
            ->assertSessionHasErrors();
    });

    it('reports a failure when Sonar declines the charge', function () {
        sonar()->respondWith('POST', PAYMENTS_SONAR_TOKENIZED_PAYMENT, paymentsDeclined());

        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_TOKENIZED_URL, paymentsTokenizedCardForm())
            ->assertRedirect(PAYMENTS_PAGE)
            ->assertSessionMissing('success')
            ->assertSessionHasErrors()
            ->assertSessionHasInput('amount', '54.99');
    });

    it('reports a generic error when Sonar rejects the charge, without repeating what Sonar said', function () {
        sonar()->failWith('POST', PAYMENTS_SONAR_TOKENIZED_PAYMENT, 422, 'Internal detail about the processor');

        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_TOKENIZED_URL, paymentsTokenizedCardForm())
            ->assertRedirect(PAYMENTS_PAGE)
            ->assertSessionMissing('success');

        expect(paymentsErrors())->toBe([__('billing.errorSubmittingPayment')]);
    });

    it('rejects card details that cannot be right before anything is sent to Sonar', function (array $fields) {
        $this->travelTo('2026-06-15 12:00:00');

        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_TOKENIZED_URL, paymentsTokenizedCardForm($fields))
            ->assertRedirect(PAYMENTS_PAGE)
            ->assertSessionMissing('success')
            ->assertSessionHasErrors();

        expect(paymentsTokenizedSonarWrites())->toBe([]);
    })->with([
        'expired last month' => [['expirationDate' => '05/2026']],
        'month thirteen' => [['expirationDate' => '13/2030']],
        'expiry without a separator' => [['expirationDate' => '122030']],
        'unknown country' => [['country' => 'XX']],
        'state of another country' => [['state' => 'ON']],
    ]);

    it('refuses a new card when card payments are disabled', function () {
        config(['customer_portal.enable_credit_card_payments' => 0]);

        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_TOKENIZED_URL, paymentsTokenizedCardForm())
            ->assertRedirect(PAYMENTS_PAGE)
            ->assertSessionMissing('success');

        expect(paymentsErrors())->toBe([__('errors.creditCardPaymentsDisabled')])
            ->and(paymentsTokenizedSonarWrites())->toBe([]);
    });

    it('fetches fresh billing data after a successful payment', function () {
        paymentsCardProcessor();
        sonar()->respondWith('POST', PAYMENTS_SONAR_TOKENIZED_PAYMENT, ['success' => true]);

        $this->withSession(customerSession())->get(PAYMENTS_PAGE)->assertOk();
        $this->withSession(customerSession())
            ->post(PAYMENTS_TOKENIZED_URL, paymentsTokenizedCardForm())
            ->assertRedirect(paymentsBillingPage());
        $this->withSession(customerSession())->get(PAYMENTS_PAGE)->assertOk();

        expect(sonar()->requestsTo('GET', PAYMENTS_ACCOUNT.'/billing_details'))->toHaveCount(2);
    });
});

describe('with a saved payment method', function () {
    it('charges the chosen method for the entered amount without needing any card field', function () {
        sonar()->respondWith('POST', PAYMENTS_SONAR_SAVED_METHOD_PAYMENT, ['success' => true]);

        $this->withSession(customerSession())
            ->post(PAYMENTS_TOKENIZED_URL, [
                'payment_method' => '6001_credit_card',
                'amount' => '25.50',
                'payment_tracker_id' => 'tracker-abc',
            ])
            ->assertRedirect(paymentsBillingPage())
            ->assertSessionHas('success', __('billing.paymentWasSuccessful'));

        expect(paymentsTokenizedSonarWrites())->toHaveCount(1)
            ->and(sonar()->requestsTo('POST', PAYMENTS_SONAR_SAVED_METHOD_PAYMENT)[0]['body'])->toBe([
                'payment_method_id' => 6001,
                'amount' => '25.50',
                'auto_apply' => true,
                'payment_tracker_id' => 'tracker-abc',
                'email_payment_receipt' => true,
            ]);
    });

    it('tells the customer to try another method when the payment fails', function (Closure $sonarAnswers) {
        $sonarAnswers();

        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_TOKENIZED_URL, ['payment_method' => '6001_credit_card', 'amount' => '54.99'])
            ->assertRedirect(PAYMENTS_PAGE)
            ->assertSessionMissing('success');

        expect(paymentsErrors())->toBe([__('billing.paymentFailedTryAnother')]);
    })->with([
        'Sonar declines' => [fn () => sonar()->respondWith('POST', PAYMENTS_SONAR_SAVED_METHOD_PAYMENT, ['success' => false])],
        'Sonar rejects the request' => [fn () => sonar()->failWith('POST', PAYMENTS_SONAR_SAVED_METHOD_PAYMENT, 422, 'Nope')],
    ]);

    it('does not charge a payment method that is not on the account', function () {
        // If the portal did send the payment, Sonar would accept it.
        sonar()->respondWith('POST', PAYMENTS_SONAR_SAVED_METHOD_PAYMENT, ['success' => true]);

        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_TOKENIZED_URL, ['payment_method' => '6999_credit_card', 'amount' => '54.99'])
            ->assertRedirect(PAYMENTS_PAGE)
            ->assertSessionMissing('success');

        expect(paymentsErrors())->toBe([__('errors.paymentMethodNotFound')])
            ->and(paymentsTokenizedSonarWrites())->toBe([]);
    });
});
