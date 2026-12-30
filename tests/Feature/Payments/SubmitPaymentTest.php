<?php

require_once __DIR__.'/Support/helpers.php';

/*
 * POST /portal/billing/payment: paying with a saved payment method or with a
 * card typed into the portal's own form. (PayPal is in PayPalPaymentTest.)
 */

const PAYMENTS_SONAR_PAYMENT = PAYMENTS_ACCOUNT.'/transactions/payments';
const PAYMENTS_SONAR_ONE_TIME_CARD = PAYMENTS_ACCOUNT.'/transactions/one_time_credit_card_payment';
const PAYMENTS_SONAR_PAYMENT_METHODS = PAYMENTS_ACCOUNT.'/payment_methods';

/** The POST requests the portal sent to Sonar, i.e. everything that could move money or store a card. */
function paymentsSonarWrites(): array
{
    return array_values(array_filter(sonar()->requests(), fn (array $request) => $request['method'] !== 'GET'));
}

describe('validation', function () {
    it('rejects an amount that is not a positive sum of money', function (mixed $amount) {
        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_PAGE, ['payment_method' => '6001_credit_card', 'amount' => $amount])
            ->assertRedirect(PAYMENTS_PAGE)
            ->assertSessionHasErrors('amount');

        expect(paymentsSonarWrites())->toBe([]);
    })->with([
        'missing' => [null],
        'empty' => [''],
        'blank' => ['   '],
        'not a number' => ['fifty'],
        'a number with a currency symbol' => ['$54.99'],
        'a number with a thousands separator' => ['1,000.00'],
        'zero' => ['0'],
        'zero with decimals' => ['0.00'],
        'negative' => ['-54.99'],
        'less than a cent' => ['0.009'],
    ]);

    it('requires every card field when paying with a new card', function (string $field) {
        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_PAGE, paymentsNewCardForm([$field => '']))
            ->assertRedirect(PAYMENTS_PAGE)
            ->assertSessionHasErrors($field);

        expect(paymentsSonarWrites())->toBe([]);
    })->with(['cc-number', 'name', 'expirationDate', 'cvc', 'line1', 'city', 'state', 'zip', 'country']);

    it('rejects a save-for-auto-pay flag that is not a boolean', function () {
        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_PAGE, paymentsNewCardForm(['makeAuto' => 'yes']))
            ->assertRedirect(PAYMENTS_PAGE)
            ->assertSessionHasErrors('makeAuto');

        expect(paymentsSonarWrites())->toBe([]);
    });

    it('redirects a guest to the login page without charging anything', function () {
        $this->post(PAYMENTS_PAGE, ['payment_method' => '6001_credit_card', 'amount' => '54.99'])->assertRedirect('/');

        expect(sonar()->requests())->toBe([]);
    });
});

describe('with a saved payment method', function () {
    it('charges the chosen method for the entered amount and returns to the billing page', function (string $choice, int $methodId) {
        sonar()->respondWith('GET', PAYMENTS_SONAR_PAYMENT_METHODS, [paymentsCard(), paymentsBankAccount()])
            ->respondWith('POST', PAYMENTS_SONAR_PAYMENT, ['success' => true]);

        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_PAGE, ['payment_method' => $choice, 'amount' => '25.50', 'payment_tracker_id' => 'tracker-abc'])
            ->assertRedirect(paymentsBillingPage())
            ->assertSessionHas('success', __('billing.paymentWasSuccessful'))
            ->assertSessionHasNoErrors();

        expect(paymentsSonarWrites())->toHaveCount(1)
            ->and(sonar()->requestsTo('POST', PAYMENTS_SONAR_PAYMENT)[0]['body'])->toBe([
                'payment_method_id' => $methodId,
                'amount' => '25.50',
                'auto_apply' => true,
                'payment_tracker_id' => 'tracker-abc',
                'email_payment_receipt' => true,
            ]);
    })->with([
        'a saved card' => ['6001_credit_card', 6001],
        'a saved bank account' => ['6002_bank_account', 6002],
    ]);

    it('sends Sonar the amount as the customer entered it', function (string $entered, string $sent) {
        sonar()->respondWith('POST', PAYMENTS_SONAR_PAYMENT, ['success' => true]);

        $this->withSession(customerSession())
            ->post(PAYMENTS_PAGE, ['payment_method' => '6001_credit_card', 'amount' => $entered])
            ->assertRedirect(paymentsBillingPage());

        expect(sonar()->requestsTo('POST', PAYMENTS_SONAR_PAYMENT)[0]['body']['amount'])->toBe($sent);
    })->with([
        'the smallest amount' => ['0.01', '0.01'],
        'a whole number' => ['55', '55'],
        'more than the balance due' => ['5000.00', '5000.00'],
        'surrounded by spaces' => ['  54.99 ', '54.99'],
    ]);

    it('ignores a security code left in the hidden new card fields', function () {
        sonar()->respondWith('POST', PAYMENTS_SONAR_PAYMENT, ['success' => true]);

        $this->withSession(customerSession())
            ->post(PAYMENTS_PAGE, ['payment_method' => '6001_credit_card', 'amount' => '54.99', 'cvc' => '12'])
            ->assertRedirect(paymentsBillingPage())
            ->assertSessionHas('success');

        expect(sonar()->requestsTo('POST', PAYMENTS_SONAR_PAYMENT))->toHaveCount(1);
    });

    it('passes the payment tracker id of the form on to Sonar so a double submit can be recognised', function () {
        sonar()->respondWith('POST', PAYMENTS_SONAR_PAYMENT, ['success' => true]);
        $form = ['payment_method' => '6001_credit_card', 'amount' => '54.99', 'payment_tracker_id' => 'tracker-abc'];

        $this->withSession(customerSession())->post(PAYMENTS_PAGE, $form)->assertRedirect(paymentsBillingPage());
        $this->withSession(customerSession())->post(PAYMENTS_PAGE, $form)->assertRedirect(paymentsBillingPage());

        expect(array_column(array_column(sonar()->requestsTo('POST', PAYMENTS_SONAR_PAYMENT), 'body'), 'payment_tracker_id'))
            ->toBe(['tracker-abc', 'tracker-abc']);
    });

    it('tells the customer to try another method when Sonar declines the payment', function () {
        sonar()->respondWith('POST', PAYMENTS_SONAR_PAYMENT, paymentsDeclined());

        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_PAGE, ['payment_method' => '6001_credit_card', 'amount' => '54.99'])
            ->assertRedirect(PAYMENTS_PAGE)
            ->assertSessionMissing('success')
            ->assertSessionHasInput('amount', '54.99');

        expect(paymentsErrors())->toBe([__('billing.paymentFailedTryAnother')]);
    });

    it('tells the customer to try another method when Sonar rejects the request, without repeating what Sonar said', function () {
        sonar()->failWith('POST', PAYMENTS_SONAR_PAYMENT, 422, 'Internal detail about the processor');

        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_PAGE, ['payment_method' => '6001_credit_card', 'amount' => '54.99'])
            ->assertRedirect(PAYMENTS_PAGE)
            ->assertSessionMissing('success');

        expect(paymentsErrors())->toBe([__('billing.paymentFailedTryAnother')]);
    });

    it('fetches fresh billing data after a successful payment', function () {
        paymentsCardProcessor();
        sonar()->respondWith('POST', PAYMENTS_SONAR_PAYMENT, ['success' => true]);

        $this->withSession(customerSession())->get(PAYMENTS_PAGE)->assertOk();
        $this->withSession(customerSession())
            ->post(PAYMENTS_PAGE, ['payment_method' => '6001_credit_card', 'amount' => '54.99'])
            ->assertRedirect(paymentsBillingPage());
        $this->withSession(customerSession())->get(PAYMENTS_PAGE)->assertOk();

        expect(sonar()->requestsTo('GET', PAYMENTS_ACCOUNT.'/billing_details'))->toHaveCount(2)
            ->and(sonar()->requestsTo('GET', PAYMENTS_ACCOUNT.'/invoices/outstanding'))->toHaveCount(2)
            ->and(sonar()->requestsTo('GET', PAYMENTS_SONAR_PAYMENT_METHODS))->toHaveCount(2);
    });

    it('does not charge a payment method that is not on the account', function (string $choice) {
        // If the portal did send the payment, Sonar would accept it.
        sonar()->respondWith('POST', PAYMENTS_SONAR_PAYMENT, ['success' => true]);

        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_PAGE, ['payment_method' => $choice, 'amount' => '54.99'])
            ->assertRedirect(PAYMENTS_PAGE)
            ->assertSessionMissing('success')
            ->assertSessionHasInput('amount', '54.99');

        expect(paymentsErrors())->toBe([__('errors.paymentMethodNotFound')])
            ->and(paymentsSonarWrites())->toBe([]);
    })->with([
        'another id' => ['6999_credit_card'],
        'not a number' => ['abc'],
    ]);

    it('tells the customer to try another method when Sonar cannot list the account\'s payment methods', function () {
        sonar()->failWith('GET', PAYMENTS_SONAR_PAYMENT_METHODS, 500, 'Internal detail about the account')
            ->respondWith('POST', PAYMENTS_SONAR_PAYMENT, ['success' => true]);

        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_PAGE, ['payment_method' => '6001_credit_card', 'amount' => '54.99'])
            ->assertRedirect(PAYMENTS_PAGE)
            ->assertSessionMissing('success');

        expect(paymentsErrors())->toBe([__('billing.paymentFailedTryAnother')])
            ->and(paymentsSonarWrites())->toBe([]);
    });
});

describe('with a new card', function () {
    it('charges the card once without storing it', function () {
        sonar()->respondWith('POST', PAYMENTS_SONAR_ONE_TIME_CARD, ['success' => true]);

        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_PAGE, paymentsNewCardForm(['amount' => '25.50']))
            ->assertRedirect(paymentsBillingPage())
            ->assertSessionHas('success', __('billing.paymentWasSuccessful'))
            ->assertSessionHasNoErrors();

        expect(paymentsSonarWrites())->toHaveCount(1)
            ->and(sonar()->requestsTo('POST', PAYMENTS_SONAR_ONE_TIME_CARD)[0]['body'])->toBe([
                'number' => '4242424242424242',
                'expiration_month' => '12',
                'expiration_year' => '2099',
                'amount' => '25.50',
                'name_on_account' => 'Ada Example',
                'line1' => '1 Main Street',
                'city' => 'Milwaukee',
                'state' => 'WI',
                'zip' => '53202',
                'country' => 'US',
                'cvc' => '123',
                'payment_tracker_id' => 'tracker-abc',
                'email_payment_receipt' => true,
            ]);
    });

    it('understands the expiry date however the customer typed it', function (string $typed, string $month, string $year) {
        $this->travelTo('2026-06-15 12:00:00');
        sonar()->respondWith('POST', PAYMENTS_SONAR_ONE_TIME_CARD, ['success' => true]);

        $this->withSession(customerSession())
            ->post(PAYMENTS_PAGE, paymentsNewCardForm(['expirationDate' => $typed]))
            ->assertRedirect(paymentsBillingPage());

        $body = sonar()->requestsTo('POST', PAYMENTS_SONAR_ONE_TIME_CARD)[0]['body'];

        expect([$body['expiration_month'], $body['expiration_year']])->toBe([$month, $year]);
    })->with([
        'two digit year' => ['07/29', '07', '2029'],
        'two digit year with spaces' => ['07 / 29', '07', '2029'],
        'four digit year' => ['07/2029', '07', '2029'],
        'single digit month' => ['7/2029', '07', '2029'],
        'the current month' => ['06/26', '06', '2026'],
    ]);

    it('saves the card for auto pay first and then charges the saved card when asked to', function () {
        sonar()->respondWith('POST', PAYMENTS_SONAR_PAYMENT_METHODS, ['id' => 6100])
            ->respondWith('POST', PAYMENTS_SONAR_PAYMENT, ['success' => true]);

        $this->withSession(customerSession())
            ->post(PAYMENTS_PAGE, paymentsNewCardForm(['amount' => '25.50', 'makeAuto' => '1']))
            ->assertRedirect(paymentsBillingPage())
            ->assertSessionHas('success', __('billing.paymentWasSuccessful'));

        $writes = paymentsSonarWrites();

        expect(array_column($writes, 'path'))->toBe([PAYMENTS_SONAR_PAYMENT_METHODS, PAYMENTS_SONAR_PAYMENT])
            ->and($writes[0]['body'])->toBe([
                'type' => 'credit card',
                'account_number' => '4242424242424242',
                'expiration_month' => '12',
                'expiration_year' => '2099',
                'name_on_account' => 'Ada Example',
                'line1' => '1 Main Street',
                'city' => 'Milwaukee',
                'state' => 'WI',
                'zip' => '53202',
                'country' => 'US',
                'cvc' => '123',
                'auto' => true,
            ])
            ->and($writes[1]['body'])->toBe([
                'payment_method_id' => 6100,
                'amount' => '25.50',
                'auto_apply' => true,
                'payment_tracker_id' => 'tracker-abc',
                'email_payment_receipt' => true,
            ]);
    });

    it('does not save the card when the auto pay box is left unticked', function (array $makeAuto) {
        sonar()->respondWith('POST', PAYMENTS_SONAR_ONE_TIME_CARD, ['success' => true]);

        $this->withSession(customerSession())
            ->post(PAYMENTS_PAGE, paymentsNewCardForm($makeAuto))
            ->assertRedirect(paymentsBillingPage());

        expect(array_column(paymentsSonarWrites(), 'path'))->toBe([PAYMENTS_SONAR_ONE_TIME_CARD]);
    })->with([
        'absent' => [[]],
        'zero' => [['makeAuto' => '0']],
    ]);

    it('charges nothing when the card cannot be saved for auto pay', function () {
        sonar()->failWith('POST', PAYMENTS_SONAR_PAYMENT_METHODS, 422, 'The card was declined');

        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_PAGE, paymentsNewCardForm(['makeAuto' => '1']))
            ->assertRedirect(PAYMENTS_PAGE)
            ->assertSessionMissing('success')
            ->assertSessionHasErrors();

        expect(array_column(paymentsSonarWrites(), 'path'))->toBe([PAYMENTS_SONAR_PAYMENT_METHODS]);
    });

    it('reports a failure when the card was saved for auto pay but the charge failed', function () {
        sonar()->respondWith('POST', PAYMENTS_SONAR_PAYMENT_METHODS, ['id' => 6100])
            ->failWith('POST', PAYMENTS_SONAR_PAYMENT, 422, 'Insufficient funds');

        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_PAGE, paymentsNewCardForm(['makeAuto' => '1']))
            ->assertRedirect(PAYMENTS_PAGE)
            ->assertSessionMissing('success')
            ->assertSessionHasErrors();
    });

    it('tells the customer why a new card payment failed', function () {
        sonar()->failWith('POST', PAYMENTS_SONAR_PAYMENT_METHODS, 422, 'The card was declined');

        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_PAGE, paymentsNewCardForm(['makeAuto' => '1']))
            ->assertRedirect(PAYMENTS_PAGE);

        expect(paymentsErrors())->toHaveCount(1)
            ->and(paymentsErrors()[0])->toContain('The card was declined')
            ->and(paymentsErrors()[0])->not->toContain('{error}');
    });

    it('reports a failure when Sonar declines the one-time charge, without repeating what the processor said', function () {
        sonar()->respondWith('POST', PAYMENTS_SONAR_ONE_TIME_CARD, paymentsDeclined());

        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_PAGE, paymentsNewCardForm())
            ->assertRedirect(PAYMENTS_PAGE)
            ->assertSessionMissing('success');

        expect(paymentsErrors())->toBe([__('errors.paymentFailedNoReason')]);
    });

    it('reports a generic error when Sonar rejects the one-time charge, without repeating what Sonar said', function () {
        sonar()->failWith('POST', PAYMENTS_SONAR_ONE_TIME_CARD, 422, 'Internal detail about the processor');

        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_PAGE, paymentsNewCardForm())
            ->assertRedirect(PAYMENTS_PAGE)
            ->assertSessionMissing('success');

        expect(paymentsErrors())->toBe([__('billing.errorSubmittingPayment')]);
    });

    it('rejects a card number that cannot be real before anything is sent to Sonar', function (string $number) {
        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_PAGE, paymentsNewCardForm(['cc-number' => $number]))
            ->assertRedirect(PAYMENTS_PAGE);

        expect(paymentsErrors())->toBe([__('errors.invalidCreditCardNumber')])
            ->and(paymentsSonarWrites())->toBe([]);
    })->with([
        'fails the checksum' => ['4242 4242 4242 4241'],
        'too short' => ['4242 4242 4242'],
        'unknown brand' => ['9999 9999 9999 9995'],
        'not digits' => ['not a card number'],
    ]);

    it('rejects card details that cannot be right before anything is sent to Sonar', function (array $fields) {
        $this->travelTo('2026-06-15 12:00:00');

        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_PAGE, paymentsNewCardForm($fields))
            ->assertRedirect(PAYMENTS_PAGE)
            ->assertSessionMissing('success')
            ->assertSessionHasErrors();

        expect(paymentsSonarWrites())->toBe([]);
    })->with([
        'expired last month' => [['expirationDate' => '05/26']],
        'expired years ago' => [['expirationDate' => '12/2020']],
        'month thirteen' => [['expirationDate' => '13/2030']],
        'expiry without a separator' => [['expirationDate' => '1230']],
        'unknown country' => [['country' => 'XX']],
        'state of another country' => [['state' => 'ON']],
    ]);

    it('rejects a security code that cannot be right before anything is sent to Sonar', function (string $cvc) {
        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_PAGE, paymentsNewCardForm(['cvc' => $cvc]))
            ->assertRedirect(PAYMENTS_PAGE);

        expect(paymentsErrors())->toBe([__('errors.invalidSecurityCode')])
            ->and(paymentsSonarWrites())->toBe([]);
    })->with([
        'too short' => ['12'],
        'not digits' => ['abc'],
    ]);

    it('says the card has expired when the expiry date is in the past', function () {
        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_PAGE, paymentsNewCardForm(['expirationDate' => '12/2020']))
            ->assertRedirect(PAYMENTS_PAGE);

        expect(paymentsErrors())->toBe([__('errors.creditCardExpired')]);
    });

    it('says the expiry date is invalid when it has no month/year separator', function () {
        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_PAGE, paymentsNewCardForm(['expirationDate' => '1230']))
            ->assertRedirect(PAYMENTS_PAGE);

        expect(paymentsErrors())->toBe([__('errors.invalidExpirationDate')]);
    });

    it('does not keep the card number or security code in the session when a payment fails', function () {
        sonar()->failWith('POST', PAYMENTS_SONAR_ONE_TIME_CARD, 422, 'Declined');

        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_PAGE, paymentsNewCardForm())
            ->assertRedirect(PAYMENTS_PAGE);

        expect(session()->getOldInput('cc-number'))->toBeNull()
            ->and(session()->getOldInput('cvc'))->toBeNull();
    });

    it('refuses a new card when card payments are disabled', function () {
        config(['customer_portal.enable_credit_card_payments' => 0]);

        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_PAGE, paymentsNewCardForm())
            ->assertRedirect(PAYMENTS_PAGE)
            ->assertSessionMissing('success');

        expect(paymentsErrors())->toBe([__('errors.creditCardPaymentsDisabled')])
            ->and(paymentsSonarWrites())->toBe([]);
    });

    it('fetches fresh billing data after a successful payment', function () {
        paymentsCardProcessor();
        sonar()->respondWith('POST', PAYMENTS_SONAR_ONE_TIME_CARD, ['success' => true]);

        $this->withSession(customerSession())->get(PAYMENTS_PAGE)->assertOk();
        $this->withSession(customerSession())->post(PAYMENTS_PAGE, paymentsNewCardForm())->assertRedirect(paymentsBillingPage());
        $this->withSession(customerSession())->get(PAYMENTS_PAGE)->assertOk();

        expect(sonar()->requestsTo('GET', PAYMENTS_ACCOUNT.'/billing_details'))->toHaveCount(2);
    });
});
