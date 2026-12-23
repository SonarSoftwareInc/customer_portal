<?php

use App\Billing\GoCardless;
use App\GoCardlessToken;

/*
 * GET /portal/billing/debit_add_success: where GoCardless sends the customer
 * after they set up a direct debit mandate.
 *
 * The portal builds its own GoCardless client with no way to point it at a
 * fake, so nothing here reaches the point of calling GoCardless: these tests
 * cover what the portal decides before that. Leaving the access token unset
 * makes the client refuse to be built, which stands in for GoCardless failing.
 */

const PAYMENTS_GOCARDLESS_RETURN = '/portal/billing/debit_add_success';

beforeEach(function () {
    config(['customer_portal.enable_gocardless' => 1, 'customer_portal.gocardless_access_token' => null]);
});

function paymentsGoCardlessToken(int $accountId = 1001, string $flowId = 'RE-ada'): GoCardlessToken
{
    return GoCardlessToken::create(['account_id' => $accountId, 'token' => 'session-'.$flowId, 'redirect_flow_id' => $flowId]);
}

it('rejects a redirect flow the portal did not start', function (array $query) {
    paymentsGoCardlessToken();

    $this->withSession(customerSession())
        ->get(PAYMENTS_GOCARDLESS_RETURN.($query ? '?'.http_build_query($query) : ''))
        ->assertRedirect(action([App\Http\Controllers\BillingController::class, 'index']));

    expect(session('errors')->all())->toBe([__('errors.invalidRedirectFlowID')])
        ->and(sonar()->requestsBeyondContact())->toBe([])
        ->and(GoCardlessToken::count())->toBe(1);
})->with([
    'unknown flow id' => [['redirect_flow_id' => 'RE-unknown']],
    'no flow id' => [[]],
]);

it('does not let one customer complete a redirect flow another customer started', function () {
    paymentsGoCardlessToken(accountId: 1001, flowId: 'RE-ada');

    $this->withSession(otherCustomerSession(['account_id' => 2002, 'contact_id' => 3003]))
        ->get(PAYMENTS_GOCARDLESS_RETURN.'?redirect_flow_id=RE-ada')
        ->assertRedirect(action([App\Http\Controllers\BillingController::class, 'index']));

    expect(session('errors')->all())->toBe([__('errors.invalidRedirectFlowID')])
        ->and(sonar()->requestsBeyondContact())->toBe([])
        ->and(GoCardlessToken::where('redirect_flow_id', 'RE-ada')->where('account_id', 1001)->exists())->toBeTrue();
});

it('adds no payment method and reports a failure when the flow cannot be completed at GoCardless', function () {
    paymentsGoCardlessToken();

    $this->withSession(customerSession())
        ->get(PAYMENTS_GOCARDLESS_RETURN.'?redirect_flow_id=RE-ada')
        ->assertRedirect(action([App\Http\Controllers\BillingController::class, 'index']));

    expect(session('errors')->all())->toBe([__('errors.invalidRedirectFlowID')])
        ->and(sonar()->requestsBeyondContact())->toBe([]);
});

it('redirects a guest to the login page', function () {
    paymentsGoCardlessToken();

    $this->get(PAYMENTS_GOCARDLESS_RETURN.'?redirect_flow_id=RE-ada')->assertRedirect('/');

    expect(sonar()->requests())->toBe([]);
});

it('cannot build a GoCardless client without an access token or with an unknown environment', function (array $settings) {
    config($settings);

    expect(fn () => new GoCardless())->toThrow(Exception::class);
})->with([
    'no access token' => [['customer_portal.gocardless_access_token' => null]],
    'unknown environment' => [[
        'customer_portal.gocardless_access_token' => 'token',
        'customer_portal.gocardless_environment' => 'staging',
    ]],
]);
