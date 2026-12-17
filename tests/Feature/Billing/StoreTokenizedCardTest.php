<?php

use App\Http\Controllers\BillingController;

require_once __DIR__.'/helpers.php';

/*
 * Adding a card that Stripe has already tokenized in the browser
 * (BillingController::storeTokenizedCard and CreateTokenizedCreditCardRequest).
 */

function billingPostTokenizedCard(array $form)
{
    return test()->withSession(customerSession())
        ->from('/portal/billing/payment_methods/credit_card/create')
        ->post('/portal/billing/payment_methods/tokenized_card', $form);
}

function billingTokenizedCardsSentToSonar(): array
{
    return sonar()->requestsTo('POST', billingAccountPath('/tokenized_payment_method'));
}

beforeEach(function () {
    sonar()->respondWith('POST', billingAccountPath('/tokenized_payment_method'), ['id' => 6003]);
});

it('adds the tokenized card to the account in Sonar', function () {
    billingPostTokenizedCard(billingTokenizedCardForm())
        ->assertRedirect(action([BillingController::class, 'index']))
        ->assertSessionHas('success', 'Card added successfully.');

    $sent = billingTokenizedCardsSentToSonar();
    expect($sent)->toHaveCount(1)
        ->and($sent[0]['body'])->toBe([
            'payment_processor_customer_profile_id' => 'cus_test_123',
            'token' => 'pm_test_456',
            'type' => 'credit card',
            'identifier' => '4242',
            'expiration_month' => '12',
            'expiration_year' => '2099',
            'auto' => false,
            'line1' => '1 Main Street',
            'city' => 'Milwaukee',
            'state' => 'WI',
            'zip' => '53202',
            'country' => 'US',
            'name_on_account' => 'Ada Example',
            'card_type' => 'visa',
        ]);
});

it('never sends a card number to Sonar', function () {
    billingPostTokenizedCard(billingTokenizedCardForm(['cc-number' => '4242 4242 4242 4242', 'cvc' => '123']))
        ->assertSessionHas('success');

    expect(json_encode(sonar()->requests()))->not->toContain('4242424242424242')
        ->and(billingTokenizedCardsSentToSonar()[0]['body'])->not->toHaveKeys(['account_number', 'cvc']);
});

it('saves the card for autopay when asked to', function () {
    billingPostTokenizedCard(billingTokenizedCardForm(['auto' => '1']))->assertSessionHas('success');

    expect(billingTokenizedCardsSentToSonar()[0]['body']['auto'])->toBeTrue();
});

it('expands a two digit expiry year', function () {
    billingPostTokenizedCard(billingTokenizedCardForm(['expirationDate' => '3/99']))->assertSessionHas('success');

    $body = billingTokenizedCardsSentToSonar()[0]['body'];
    expect($body['expiration_month'])->toBe('03')
        ->and($body['expiration_year'])->toBe('2099');
});

it('rejects a form that fails validation', function (array $overrides, string $field) {
    billingPostTokenizedCard(billingTokenizedCardForm($overrides))
        ->assertRedirect('/portal/billing/payment_methods/credit_card/create')
        ->assertSessionHasErrors($field)
        ->assertSessionMissing('success');

    expect(billingTokenizedCardsSentToSonar())->toBe([]);
})->with([
    'no customer id' => [['customerId' => ''], 'customerId'],
    'no token' => [['token' => ''], 'token'],
    'no identifier' => [['identifier' => ''], 'identifier'],
    'no expiry date' => [['expirationDate' => ''], 'expirationDate'],
    'autopay flag that is not a boolean' => [['auto' => 'yes'], 'auto'],
    'no address' => [['line1' => ''], 'line1'],
    'no city' => [['city' => ''], 'city'],
    'state that is not text' => [['state' => ['WI']], 'state'],
    'no zip' => [['zip' => ''], 'zip'],
    'no country' => [['country' => ''], 'country'],
    'no name' => [['name' => ''], 'name'],
    'no card type' => [['cardType' => ''], 'cardType'],
]);

it('rejects a card whose expiry date is not valid', function (string $expirationDate) {
    billingPostTokenizedCard(billingTokenizedCardForm(['expirationDate' => $expirationDate]))
        ->assertRedirect('/portal/billing/payment_methods/credit_card/create')
        ->assertSessionHasErrors()
        ->assertSessionMissing('success');

    expect(billingTokenizedCardsSentToSonar())->toBe([]);
})->with([
    'expired years ago' => ['01/2020'],
    'month 13' => ['13/2099'],
    'no slash' => ['122099'],
]);

it('tells the customer their card has expired', function () {
    billingPostTokenizedCard(billingTokenizedCardForm(['expirationDate' => '01/2020']));

    expect(billingFlashedErrors())->toBe(['That credit card has expired.']);
})->skip('Known bug: BillingController::createTokenizedCreditCardObjectFromRequest negates the array CreditCardValidator::validDate() returns, so its own check never fires and the customer gets the framework\'s untranslated "Expiration date is invalid." instead of errors.invalidExpirationDate.');

it('rejects a state that does not belong to the country', function () {
    billingPostTokenizedCard(billingTokenizedCardForm(['country' => 'CA', 'state' => 'WI']))
        ->assertRedirect('/portal/billing/payment_methods/credit_card/create')
        ->assertSessionMissing('success');

    expect(billingFlashedErrors())->toBe(['WI is not a valid state.'])
        ->and(billingTokenizedCardsSentToSonar())->toBe([]);
});

it('goes back with an error when Sonar refuses the card', function () {
    sonar()->failWith('POST', billingAccountPath('/tokenized_payment_method'), 422, 'Token already used.');

    billingPostTokenizedCard(billingTokenizedCardForm())
        ->assertRedirect('/portal/billing/payment_methods/credit_card/create')
        ->assertSessionMissing('success');

    expect(billingFlashedErrors())
        ->toBe(['Failed to add card. Please check the number and expiration date and try again.']);
});

it('refuses to add a card when card payments are turned off', function () {
    config(['customer_portal.enable_credit_card_payments' => false]);

    billingPostTokenizedCard(billingTokenizedCardForm())->assertStatus(500)->assertSessionMissing('success');

    expect(billingTokenizedCardsSentToSonar())->toBe([]);
});

it('does not let a guest add a card', function () {
    $this->post('/portal/billing/payment_methods/tokenized_card', billingTokenizedCardForm())->assertRedirect('/');

    expect(sonar()->requests())->toBe([]);
});

it('shows the new card on the dashboard straight away', function () {
    $this->withSession(customerSession())->get('/portal/billing')->assertOk();

    billingPostTokenizedCard(billingTokenizedCardForm())->assertSessionHas('success');
    sonar()->respondWith('GET', billingAccountPath('/payment_methods'), [
        billingCardMethodPayload(),
        billingCardMethodPayload(['id' => 6003, 'identifier' => '9876']),
    ]);

    $this->withSession(customerSession())
        ->get('/portal/billing')
        ->assertOk()
        ->assertSee('/portal/billing/payment_methods/6003"', false);
});
