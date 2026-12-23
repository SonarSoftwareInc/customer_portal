<?php

use App\PaypalTemporaryToken;
use Tests\Feature\Payments\Support\FakePayPal;

require_once __DIR__.'/Support/helpers.php';

/*
 * Paying with PayPal: the portal creates a PayPal payment and a temporary token,
 * sends the customer to PayPal, and PayPal sends them back to the "complete" or
 * "cancel" URL carrying that token. On completion the portal executes the
 * payment at PayPal and records it in Sonar.
 */

const PAYMENTS_SONAR_PAYPAL = PAYMENTS_ACCOUNT.'/transactions/paypal_payments';
const PAYMENTS_PAYPAL_APPROVAL_URL = 'https://www.paypal.com/cgi-bin/webscr?cmd=_express-checkout&token=EC-123';

/** A payment as PayPal describes it once the customer has approved it and it was executed. */
function paymentsPayPalPayment(array $overrides = []): array
{
    return array_merge([
        'id' => 'PAY-123',
        'intent' => 'sale',
        'state' => 'approved',
        'transactions' => [[
            'amount' => ['total' => '25.50', 'currency' => 'USD'],
            'related_resources' => [[
                'sale' => ['id' => 'SALE-789', 'state' => 'completed', 'amount' => ['total' => '25.50', 'currency' => 'USD']],
            ]],
        ]],
    ], $overrides);
}

function paymentsPayPalToken(int $accountId = 1001, string $token = 'token-of-ada', ?string $paymentId = 'PAY-123'): PaypalTemporaryToken
{
    return PaypalTemporaryToken::create(['account_id' => $accountId, 'token' => $token, 'payment_id' => $paymentId]);
}

/** paymentsPayPalPayment() with the sale PayPal reports changed by $sale. */
function paymentsPayPalPaymentWithSale(array $sale): array
{
    $payment = paymentsPayPalPayment();
    $payment['transactions'][0]['related_resources'][0]['sale'] = array_merge(
        $payment['transactions'][0]['related_resources'][0]['sale'],
        $sale
    );

    return $payment;
}

function paymentsPayPalReturnUrl(string $token, string $outcome = 'complete', array $query = []): string
{
    return "/portal/billing/paypal/$token/$outcome".($query ? '?'.http_build_query($query) : '');
}

beforeEach(function () {
    $this->paypal = FakePayPal::install();

    config([
        'customer_portal.paypal_enabled' => true,
        'customer_portal.paypal_api_client_id' => 'client-id',
        'customer_portal.paypal_api_client_secret' => 'client-secret',
        'customer_portal.paypal_currency_code' => 'USD',
        'customer_portal.company_name' => 'Example Fibre',
    ]);
});

afterEach(function () {
    FakePayPal::uninstall();
});

describe('starting a payment', function () {
    beforeEach(function () {
        $this->paypal->respondWith('POST', '/v1/payments/payment', [
            'id' => 'PAY-123',
            'state' => 'created',
            'links' => [
                ['href' => 'https://api.paypal.com/v1/payments/payment/PAY-123', 'rel' => 'self', 'method' => 'GET'],
                ['href' => PAYMENTS_PAYPAL_APPROVAL_URL, 'rel' => 'approval_url', 'method' => 'REDIRECT'],
            ],
        ], 201);
    });

    it('sends the customer to PayPal to approve the payment', function () {
        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_PAGE, ['payment_method' => 'paypal', 'amount' => '25.50'])
            ->assertRedirect(PAYMENTS_PAYPAL_APPROVAL_URL)
            ->assertSessionHasNoErrors();
    });

    it('asks PayPal for a sale of the entered amount in the configured currency', function () {
        config(['customer_portal.paypal_currency_code' => 'CAD']);

        $this->withSession(customerSession())->post(PAYMENTS_PAGE, ['payment_method' => 'paypal', 'amount' => '25.50']);

        $requests = $this->paypal->requestsTo('POST', '/v1/payments/payment');

        expect($requests)->toHaveCount(1)
            ->and($requests[0]['authorization'])->toBe('Bearer fake-paypal-access-token')
            ->and($requests[0]['body']['intent'])->toBe('sale')
            ->and($requests[0]['body']['payer'])->toBe(['payment_method' => 'paypal'])
            ->and($requests[0]['body']['transactions'])->toHaveCount(1)
            ->and($requests[0]['body']['transactions'][0]['amount'])->toBe(['currency' => 'CAD', 'total' => '25.50'])
            ->and($requests[0]['body']['transactions'][0]['description'])->toBe('Payment to Example Fibre')
            ->and($requests[0]['body']['transactions'][0]['invoice_number'])->not->toBeEmpty();
    });

    it('signs in to PayPal with the configured API credentials', function () {
        $this->withSession(customerSession())->post(PAYMENTS_PAGE, ['payment_method' => 'paypal', 'amount' => '25.50']);

        expect($this->paypal->requestsTo('POST', '/v1/oauth2/token')[0]['authorization'])
            ->toBe('Basic '.base64_encode('client-id:client-secret'));
    });

    it('always sends PayPal an amount with two decimals', function (string $entered, string $total) {
        $this->withSession(customerSession())->post(PAYMENTS_PAGE, ['payment_method' => 'paypal', 'amount' => $entered]);

        expect($this->paypal->requestsTo('POST', '/v1/payments/payment')[0]['body']['transactions'][0]['amount']['total'])
            ->toBe($total);
    })->with([
        'whole number' => ['25', '25.00'],
        'one decimal' => ['25.5', '25.50'],
        'two decimals' => ['25.55', '25.55'],
        'thousands' => ['1234.5', '1234.50'],
        'the smallest amount' => ['0.01', '0.01'],
    ]);

    it('gives PayPal return and cancel URLs that carry a new token belonging to the customer', function () {
        $this->withSession(customerSession())->post(PAYMENTS_PAGE, ['payment_method' => 'paypal', 'amount' => '25.50']);

        $token = PaypalTemporaryToken::sole();
        $redirectUrls = $this->paypal->requestsTo('POST', '/v1/payments/payment')[0]['body']['redirect_urls'];

        expect($token->account_id)->toEqual(1001)
            ->and(strlen($token->token))->toBe(32)
            ->and($redirectUrls)->toBe([
                'return_url' => "http://localhost/portal/billing/paypal/{$token->token}/complete",
                'cancel_url' => "http://localhost/portal/billing/paypal/{$token->token}/cancel",
            ]);
    });

    it('gives every payment its own token and PayPal invoice number', function () {
        $this->withSession(customerSession())->post(PAYMENTS_PAGE, ['payment_method' => 'paypal', 'amount' => '25.50']);
        $this->withSession(customerSession())->post(PAYMENTS_PAGE, ['payment_method' => 'paypal', 'amount' => '25.50']);

        $invoiceNumbers = array_map(
            fn (array $request) => $request['body']['transactions'][0]['invoice_number'],
            $this->paypal->requestsTo('POST', '/v1/payments/payment')
        );

        expect(PaypalTemporaryToken::pluck('token')->unique())->toHaveCount(2)
            ->and(array_unique($invoiceNumbers))->toHaveCount(2);
    });

    it('records nothing in Sonar until PayPal sends the customer back', function () {
        $this->withSession(customerSession())->post(PAYMENTS_PAGE, ['payment_method' => 'paypal', 'amount' => '25.50']);

        expect(sonar()->requestsBeyondContact())->toBe([]);
    });

    it('validates the amount before talking to PayPal', function (mixed $amount) {
        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_PAGE, ['payment_method' => 'paypal', 'amount' => $amount])
            ->assertRedirect(PAYMENTS_PAGE)
            ->assertSessionHasErrors('amount');

        expect($this->paypal->requests())->toBe([])
            ->and(PaypalTemporaryToken::count())->toBe(0);
    })->with([
        'missing' => [null],
        'not a number' => ['fifty'],
        'zero' => ['0'],
        'negative' => ['-25.50'],
    ]);

    it('tells the customer to try another method when PayPal refuses the payment', function () {
        $this->paypal->failWith('POST', '/v1/payments/payment', 400);

        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_PAGE, ['payment_method' => 'paypal', 'amount' => '25.50'])
            ->assertRedirect(PAYMENTS_PAGE);

        expect(paymentsErrors())->toBe([__('errors.paypalFailed')]);
    });

    it('tells the customer to try another method when the PayPal credentials are wrong', function () {
        $this->paypal->respondWith('POST', '/v1/oauth2/token', ['error' => 'invalid_client'], 401);

        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_PAGE, ['payment_method' => 'paypal', 'amount' => '25.50'])
            ->assertRedirect(PAYMENTS_PAGE);

        expect(paymentsErrors())->toBe([__('errors.paypalFailed')])
            ->and($this->paypal->requestsTo('POST', '/v1/payments/payment'))->toBe([]);
    });

    it('refuses to start a PayPal payment when PayPal is disabled', function () {
        config(['customer_portal.paypal_enabled' => false]);

        $this->withSession(customerSession())
            ->from(PAYMENTS_PAGE)
            ->post(PAYMENTS_PAGE, ['payment_method' => 'paypal', 'amount' => '25.50'])
            ->assertRedirect(PAYMENTS_PAGE);

        expect(paymentsErrors())->toBe([__('errors.paypalFailed')])
            ->and($this->paypal->requests())->toBe([])
            ->and(PaypalTemporaryToken::count())->toBe(0);
    });
});

describe('completing a payment', function () {
    beforeEach(function () {
        $this->paypal
            ->respondWith('GET', '/v1/payments/payment/PAY-123', paymentsPayPalPayment())
            ->respondWith('POST', '/v1/payments/payment/PAY-123/execute', paymentsPayPalPayment());

        sonar()->respondWith('POST', PAYMENTS_SONAR_PAYPAL, ['success' => true]);
    });

    it('executes the approved payment at PayPal and records it in Sonar', function () {
        paymentsPayPalToken();

        $this->withSession(customerSession())
            ->get(paymentsPayPalReturnUrl('token-of-ada', 'complete', ['paymentId' => 'PAY-123', 'PayerID' => 'PAYER-456']))
            ->assertOk()
            ->assertSee(__('billing.paypalSuccess'));

        expect($this->paypal->requestsTo('POST', '/v1/payments/payment/PAY-123/execute'))->toHaveCount(1)
            ->and($this->paypal->requestsTo('POST', '/v1/payments/payment/PAY-123/execute')[0]['body'])->toBe(['payer_id' => 'PAYER-456'])
            ->and(sonar()->requestsTo('POST', PAYMENTS_SONAR_PAYPAL))->toHaveCount(1)
            ->and(sonar()->requestsTo('POST', PAYMENTS_SONAR_PAYPAL)[0]['body'])->toBe([
                'amount' => '25.50',
                'transaction_id' => 'SALE-789',
                'email_payment_receipt' => true,
            ]);
    });

    it('records the amount PayPal actually collected, not anything the browser sends', function () {
        paymentsPayPalToken();
        $collected = paymentsPayPalPayment();
        $collected['transactions'][0]['related_resources'][0]['sale']['amount']['total'] = '1234.5';
        $this->paypal->respondWith('GET', '/v1/payments/payment/PAY-123', $collected);

        $this->withSession(customerSession())
            ->get(paymentsPayPalReturnUrl('token-of-ada', 'complete', ['paymentId' => 'PAY-123', 'PayerID' => 'PAYER-456', 'amount' => '0.01']))
            ->assertOk();

        expect(sonar()->requestsTo('POST', PAYMENTS_SONAR_PAYPAL)[0]['body']['amount'])->toBe('1234.50');
    });

    it('uses up the token, so following the return link again records nothing more', function () {
        paymentsPayPalToken();
        $url = paymentsPayPalReturnUrl('token-of-ada', 'complete', ['paymentId' => 'PAY-123', 'PayerID' => 'PAYER-456']);

        $this->withSession(customerSession())->get($url)->assertOk()->assertSee(__('billing.paypalSuccess'));
        $this->withSession(customerSession())->get($url)->assertOk()->assertSee(__('errors.paypalTokenInvalid'));

        expect(PaypalTemporaryToken::count())->toBe(0)
            ->and($this->paypal->requestsTo('POST', '/v1/payments/payment/PAY-123/execute'))->toHaveCount(1)
            ->and(sonar()->requestsTo('POST', PAYMENTS_SONAR_PAYPAL))->toHaveCount(1);
    });

    it('fetches fresh billing data after the payment', function () {
        paymentsCardProcessor();
        paymentsPayPalToken();

        $this->withSession(customerSession())->get(PAYMENTS_PAGE)->assertOk();
        $this->withSession(customerSession())
            ->get(paymentsPayPalReturnUrl('token-of-ada', 'complete', ['paymentId' => 'PAY-123', 'PayerID' => 'PAYER-456']))
            ->assertOk();
        $this->withSession(customerSession())->get(PAYMENTS_PAGE)->assertOk();

        expect(sonar()->requestsTo('GET', PAYMENTS_ACCOUNT.'/billing_details'))->toHaveCount(2);
    });

    it('completes a payment started in the portal when PayPal sends the customer back with it', function () {
        $this->paypal->respondWith('POST', '/v1/payments/payment', [
            'id' => 'PAY-123',
            'state' => 'created',
            'links' => [['href' => PAYMENTS_PAYPAL_APPROVAL_URL, 'rel' => 'approval_url', 'method' => 'REDIRECT']],
        ], 201);

        $this->withSession(customerSession())->post(PAYMENTS_PAGE, ['payment_method' => 'paypal', 'amount' => '25.50']);
        $returnUrl = $this->paypal->requestsTo('POST', '/v1/payments/payment')[0]['body']['redirect_urls']['return_url'];

        $this->withSession(customerSession())
            ->get($returnUrl.'?'.http_build_query(['paymentId' => 'PAY-123', 'PayerID' => 'PAYER-456']))
            ->assertOk()
            ->assertSee(__('billing.paypalSuccess'));

        expect(sonar()->requestsTo('POST', PAYMENTS_SONAR_PAYPAL))->toHaveCount(1);
    });

    it('applies nothing when PayPal sends the customer back with a payment other than the one started with the token', function (?string $startedPayment, string $returnedPayment) {
        paymentsPayPalToken(paymentId: $startedPayment);
        $this->paypal
            ->respondWith('GET', "/v1/payments/payment/$returnedPayment", paymentsPayPalPayment(['id' => $returnedPayment]))
            ->respondWith('POST', "/v1/payments/payment/$returnedPayment/execute", paymentsPayPalPayment(['id' => $returnedPayment]));

        $this->withSession(customerSession())
            ->get(paymentsPayPalReturnUrl('token-of-ada', 'complete', ['paymentId' => $returnedPayment, 'PayerID' => 'PAYER-456']))
            ->assertOk()
            ->assertSee(__('errors.paypalTokenInvalid'))
            ->assertDontSee(__('billing.paypalSuccess'));

        expect($this->paypal->requests())->toBe([])
            ->and(sonar()->requestsBeyondContact())->toBe([])
            ->and(PaypalTemporaryToken::count())->toBe(0);
    })->with([
        'another payment' => ['PAY-123', 'PAY-999'],
        'a token with no payment' => [null, 'PAY-123'],
    ]);

    it('applies nothing when PayPal has not completed the sale', function (string $saleState) {
        paymentsPayPalToken();
        $this->paypal->respondWith('GET', '/v1/payments/payment/PAY-123', paymentsPayPalPaymentWithSale(['state' => $saleState]));

        $this->withSession(customerSession())
            ->get(paymentsPayPalReturnUrl('token-of-ada', 'complete', ['paymentId' => 'PAY-123', 'PayerID' => 'PAYER-456']))
            ->assertOk()
            ->assertSee(__('errors.failedToApplyPaypalPayment'))
            ->assertDontSee(__('billing.paypalSuccess'));

        expect(sonar()->requestsBeyondContact())->toBe([]);
    })->with(['pending', 'denied']);

    it('applies nothing when the sale is in a currency other than the configured one', function () {
        paymentsPayPalToken();
        $this->paypal->respondWith('GET', '/v1/payments/payment/PAY-123', paymentsPayPalPaymentWithSale([
            'amount' => ['total' => '25.50', 'currency' => 'JPY'],
        ]));

        $this->withSession(customerSession())
            ->get(paymentsPayPalReturnUrl('token-of-ada', 'complete', ['paymentId' => 'PAY-123', 'PayerID' => 'PAYER-456']))
            ->assertOk()
            ->assertSee(__('errors.failedToApplyPaypalPayment'))
            ->assertDontSee(__('billing.paypalSuccess'));

        expect(sonar()->requestsBeyondContact())->toBe([]);
    });

    it('applies nothing when PayPal reports no sale for the payment', function () {
        paymentsPayPalToken();
        $this->paypal->respondWith('GET', '/v1/payments/payment/PAY-123', paymentsPayPalPayment([
            'transactions' => [['amount' => ['total' => '25.50', 'currency' => 'USD'], 'related_resources' => []]],
        ]));

        $this->withSession(customerSession())
            ->get(paymentsPayPalReturnUrl('token-of-ada', 'complete', ['paymentId' => 'PAY-123', 'PayerID' => 'PAYER-456']))
            ->assertOk()
            ->assertSee(__('errors.failedToApplyPaypalPayment'));

        expect(sonar()->requestsBeyondContact())->toBe([]);
    });

    it('applies nothing when PayPal reports a completed sale without an amount', function () {
        paymentsPayPalToken();
        $this->paypal->respondWith('GET', '/v1/payments/payment/PAY-123', paymentsPayPalPayment([
            'transactions' => [[
                'amount' => ['total' => '25.50', 'currency' => 'USD'],
                'related_resources' => [['sale' => ['id' => 'SALE-789', 'state' => 'completed']]],
            ]],
        ]));

        $this->withSession(customerSession())
            ->get(paymentsPayPalReturnUrl('token-of-ada', 'complete', ['paymentId' => 'PAY-123', 'PayerID' => 'PAYER-456']))
            ->assertOk()
            ->assertSee(__('errors.failedToApplyPaypalPayment'));

        expect(sonar()->requestsBeyondContact())->toBe([]);
    });

    it('records a completed sale in the configured currency', function () {
        config(['customer_portal.paypal_currency_code' => 'CAD']);
        paymentsPayPalToken();
        $this->paypal->respondWith('GET', '/v1/payments/payment/PAY-123', paymentsPayPalPaymentWithSale([
            'amount' => ['total' => '25.50', 'currency' => 'CAD'],
        ]));

        $this->withSession(customerSession())
            ->get(paymentsPayPalReturnUrl('token-of-ada', 'complete', ['paymentId' => 'PAY-123', 'PayerID' => 'PAYER-456']))
            ->assertOk()
            ->assertSee(__('billing.paypalSuccess'));

        expect(sonar()->requestsTo('POST', PAYMENTS_SONAR_PAYPAL))->toHaveCount(1);
    });

    it('rejects a token that does not exist', function () {
        $this->withSession(customerSession())
            ->get(paymentsPayPalReturnUrl('made-up-token', 'complete', ['paymentId' => 'PAY-123', 'PayerID' => 'PAYER-456']))
            ->assertOk()
            ->assertSee(__('errors.paypalTokenInvalid'))
            ->assertDontSee(__('billing.paypalSuccess'));

        expect($this->paypal->requests())->toBe([])
            ->and(sonar()->requestsBeyondContact())->toBe([]);
    });

    it('does not let one customer complete a payment with another customer\'s token', function () {
        paymentsPayPalToken(accountId: 1001, token: 'token-of-ada');

        $this->withSession(otherCustomerSession(['account_id' => 2002, 'contact_id' => 3003]))
            ->get(paymentsPayPalReturnUrl('token-of-ada', 'complete', ['paymentId' => 'PAY-123', 'PayerID' => 'PAYER-456']))
            ->assertOk()
            ->assertSee(__('errors.paypalTokenInvalid'));

        expect($this->paypal->requests())->toBe([])
            ->and(sonar()->requestsBeyondContact())->toBe([])
            ->and(PaypalTemporaryToken::where('token', 'token-of-ada')->where('account_id', 1001)->exists())->toBeTrue();
    });

    it('records the payment on the account of the customer who owns the token', function () {
        paymentsPayPalToken(accountId: 2002, token: 'token-of-grace');
        sonar()->respondWith('POST', '/accounts/2002/transactions/paypal_payments', ['success' => true]);

        $this->withSession(otherCustomerSession(['account_id' => 2002, 'contact_id' => 3003]))
            ->get(paymentsPayPalReturnUrl('token-of-grace', 'complete', ['paymentId' => 'PAY-123', 'PayerID' => 'PAYER-456']))
            ->assertOk()
            ->assertSee(__('billing.paypalSuccess'));

        expect(sonar()->requestsTo('POST', '/accounts/2002/transactions/paypal_payments'))->toHaveCount(1)
            ->and(sonar()->requestsTo('POST', PAYMENTS_SONAR_PAYPAL))->toBe([]);
    });

    it('applies nothing when PayPal sent the customer back without payment details, and uses up the token', function (array $query) {
        paymentsPayPalToken();

        $this->withSession(customerSession())
            ->get(paymentsPayPalReturnUrl('token-of-ada', 'complete', $query))
            ->assertOk()
            ->assertSee(__('errors.missingPaypalInformation'));

        expect($this->paypal->requests())->toBe([])
            ->and(sonar()->requestsBeyondContact())->toBe([])
            ->and(PaypalTemporaryToken::count())->toBe(0);
    })->with([
        'nothing' => [[]],
        'no payer' => [['paymentId' => 'PAY-123']],
        'no payment' => [['PayerID' => 'PAYER-456']],
    ]);

    it('applies nothing when PayPal fails to execute the payment', function () {
        paymentsPayPalToken();
        $this->paypal->failWith('POST', '/v1/payments/payment/PAY-123/execute', 400, 'PAYMENT_NOT_APPROVED_FOR_EXECUTION');

        $this->withSession(customerSession())
            ->get(paymentsPayPalReturnUrl('token-of-ada', 'complete', ['paymentId' => 'PAY-123', 'PayerID' => 'PAYER-456']))
            ->assertOk()
            ->assertSee(__('errors.paypalGenericError'));

        expect(sonar()->requestsBeyondContact())->toBe([]);
    });

    it('applies nothing when the executed payment is not approved', function (string $state) {
        paymentsPayPalToken();
        $this->paypal
            ->respondWith('GET', '/v1/payments/payment/PAY-123', paymentsPayPalPayment(['state' => $state]))
            ->respondWith('POST', '/v1/payments/payment/PAY-123/execute', paymentsPayPalPayment(['state' => $state]));

        $this->withSession(customerSession())
            ->get(paymentsPayPalReturnUrl('token-of-ada', 'complete', ['paymentId' => 'PAY-123', 'PayerID' => 'PAYER-456']))
            ->assertOk()
            ->assertSee(__('errors.paymentNotApproved'));

        expect(sonar()->requestsBeyondContact())->toBe([]);
    })->with(['failed', 'created']);

    it('accepts the approved state in any letter case', function () {
        paymentsPayPalToken();
        $this->paypal->respondWith('GET', '/v1/payments/payment/PAY-123', paymentsPayPalPayment(['state' => 'APPROVED']));

        $this->withSession(customerSession())
            ->get(paymentsPayPalReturnUrl('token-of-ada', 'complete', ['paymentId' => 'PAY-123', 'PayerID' => 'PAYER-456']))
            ->assertOk()
            ->assertSee(__('billing.paypalSuccess'));
    });

    it('tells the customer not to pay again when PayPal took the money but Sonar could not record it', function () {
        paymentsPayPalToken();
        sonar()->failWith('POST', PAYMENTS_SONAR_PAYPAL, 500, 'Sonar is unavailable');

        $this->withSession(customerSession())
            ->get(paymentsPayPalReturnUrl('token-of-ada', 'complete', ['paymentId' => 'PAY-123', 'PayerID' => 'PAYER-456']))
            ->assertOk()
            ->assertSee(__('errors.failedToApplyPaypalPayment'))
            ->assertDontSee(__('billing.paypalSuccess'));
    });

    it('shows the PayPal error page when PayPal does not know the payment', function () {
        paymentsPayPalToken(paymentId: 'PAY-unknown');
        $this->paypal->failWith('GET', '/v1/payments/payment/PAY-unknown', 404, 'INVALID_RESOURCE_ID');

        $this->withSession(customerSession())
            ->get(paymentsPayPalReturnUrl('token-of-ada', 'complete', ['paymentId' => 'PAY-unknown', 'PayerID' => 'PAYER-456']))
            ->assertOk()
            ->assertSee(__('errors.paypalGenericError'));
    });

    it('redirects a guest to the login page and leaves the token alone', function () {
        paymentsPayPalToken();

        $this->get(paymentsPayPalReturnUrl('token-of-ada', 'complete', ['paymentId' => 'PAY-123', 'PayerID' => 'PAYER-456']))
            ->assertRedirect('/');

        expect(PaypalTemporaryToken::count())->toBe(1)
            ->and($this->paypal->requests())->toBe([])
            ->and(sonar()->requestsBeyondContact())->toBe([]);
    });
});

describe('cancelling a payment', function () {
    it('shows the cancellation page and discards the token', function () {
        paymentsPayPalToken();

        $this->withSession(customerSession())
            ->get(paymentsPayPalReturnUrl('token-of-ada', 'cancel'))
            ->assertOk()
            ->assertSee(__('billing.paypalCancelled'));

        expect(PaypalTemporaryToken::count())->toBe(0)
            ->and($this->paypal->requests())->toBe([])
            ->and(sonar()->requestsBeyondContact())->toBe([]);
    });

    it('makes the token useless for completing the payment afterwards', function () {
        paymentsPayPalToken();

        $this->withSession(customerSession())->get(paymentsPayPalReturnUrl('token-of-ada', 'cancel'))->assertOk();
        $this->withSession(customerSession())
            ->get(paymentsPayPalReturnUrl('token-of-ada', 'complete', ['paymentId' => 'PAY-123', 'PayerID' => 'PAYER-456']))
            ->assertOk()
            ->assertSee(__('errors.paypalTokenInvalid'));

        expect(sonar()->requestsBeyondContact())->toBe([]);
    });

    it('does not let one customer cancel another customer\'s token', function () {
        paymentsPayPalToken(accountId: 1001, token: 'token-of-ada');

        $this->withSession(otherCustomerSession(['account_id' => 2002, 'contact_id' => 3003]))
            ->get(paymentsPayPalReturnUrl('token-of-ada', 'cancel'))
            ->assertOk()
            ->assertSee(__('billing.paypalCancelled'));

        expect(PaypalTemporaryToken::where('token', 'token-of-ada')->where('account_id', 1001)->exists())->toBeTrue();
    });

    it('shows the cancellation page for a token that does not exist', function () {
        $this->withSession(customerSession())
            ->get(paymentsPayPalReturnUrl('made-up-token', 'cancel'))
            ->assertOk()
            ->assertSee(__('billing.paypalCancelled'));
    });

    it('redirects a guest to the login page and leaves the token alone', function () {
        paymentsPayPalToken();

        $this->get(paymentsPayPalReturnUrl('token-of-ada', 'cancel'))->assertRedirect('/');

        expect(PaypalTemporaryToken::count())->toBe(1);
    });
});

describe('the sonar:test:paypal command', function () {
    it('confirms credentials PayPal accepts', function () {
        $this->paypal->respondWith('GET', '/v1/notifications/webhooks', ['webhooks' => []]);

        $this->artisan('sonar:test:paypal')
            ->expectsOutput('Credentials tested successfully.')
            ->assertExitCode(0);

        expect($this->paypal->requestsTo('POST', '/v1/oauth2/token')[0]['authorization'])
            ->toBe('Basic '.base64_encode('client-id:client-secret'));
    });

    it('reports credentials PayPal rejects, with the reason', function () {
        $this->paypal->respondWith('POST', '/v1/oauth2/token', ['error' => 'invalid_client'], 401);

        $this->artisan('sonar:test:paypal')
            ->expectsOutputToContain('Credentials failed!')
            ->expectsOutputToContain('Specific error was:')
            ->doesntExpectOutput('Credentials tested successfully.');
    });

    it('does not contact PayPal when PayPal is disabled', function () {
        config(['customer_portal.paypal_enabled' => false]);

        $this->artisan('sonar:test:paypal')
            ->expectsOutput('PayPal is not enabled in the customer portal configuration.')
            ->doesntExpectOutput('Credentials tested successfully.');

        expect($this->paypal->requests())->toBe([]);
    });
});
