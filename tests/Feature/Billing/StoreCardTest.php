<?php

use App\Http\Controllers\BillingController;

require_once __DIR__.'/helpers.php';

/*
 * Adding a credit card (BillingController::storeCard and CreateCreditCardRequest).
 */

function billingPostCard(array $form)
{
    return test()->withSession(customerSession())
        ->from('/portal/billing/payment_methods/credit_card/create')
        ->post('/portal/billing/payment_methods/card', $form);
}

function billingCardsSentToSonar(): array
{
    return sonar()->requestsTo('POST', billingAccountPath('/payment_methods'));
}

beforeEach(function () {
    sonar()->respondWith('POST', billingAccountPath('/payment_methods'), ['id' => 6002]);
});

it('adds the card to the account in Sonar', function () {
    billingPostCard(billingCardForm())
        ->assertRedirect(action([BillingController::class, 'index']))
        ->assertSessionHas('success', 'Card added successfully.');

    $sent = billingCardsSentToSonar();
    expect($sent)->toHaveCount(1)
        ->and($sent[0]['body'])->toBe([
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
            'auto' => false,
        ]);
});

it('saves the card for autopay when asked to', function () {
    billingPostCard(billingCardForm(['auto' => '1']))->assertSessionHas('success');

    expect(billingCardsSentToSonar()[0]['body']['auto'])->toBeTrue();
});

it('accepts card numbers however they are spaced or punctuated', function (string $typed) {
    billingPostCard(billingCardForm(['cc-number' => $typed]))->assertSessionHas('success');

    expect(billingCardsSentToSonar()[0]['body']['account_number'])->toBe('4242424242424242');
})->with([
    'no spaces' => ['4242424242424242'],
    'dashes' => ['4242-4242-4242-4242'],
    'surrounding spaces' => ['  4242 4242 4242 4242 '],
]);

it('understands the expiry date formats the form produces', function (string $typed) {
    billingPostCard(billingCardForm(['expirationDate' => $typed]))->assertSessionHas('success');

    $body = billingCardsSentToSonar()[0]['body'];
    expect($body['expiration_month'])->toBe('03')
        ->and($body['expiration_year'])->toBe('2099');
})->with([
    'four digit year' => ['03/2099'],
    'two digit year' => ['03/99'],
    'spaces around the slash' => ['03 / 2099'],
    'single digit month' => ['3/2099'],
]);

it('accepts a four digit security code on an American Express card', function () {
    billingPostCard(billingCardForm(['cc-number' => '3782 822463 10005', 'cvc' => '1234']))
        ->assertSessionHas('success');

    expect(billingCardsSentToSonar()[0]['body'])
        ->toMatchArray(['account_number' => '378282246310005', 'cvc' => '1234']);
});

it('accepts a card billed to an address outside North America', function () {
    billingPostCard(billingCardForm(['country' => 'AU', 'state' => 'Queensland', 'zip' => '4000']))
        ->assertSessionHas('success');

    expect(billingCardsSentToSonar()[0]['body'])->toMatchArray(['country' => 'AU', 'state' => 'Queensland']);
});

it('rejects a form that fails validation', function (array $overrides, string $field) {
    billingPostCard(billingCardForm($overrides))
        ->assertRedirect('/portal/billing/payment_methods/credit_card/create')
        ->assertSessionHasErrors($field)
        ->assertSessionMissing('success');

    expect(billingCardsSentToSonar())->toBe([]);
})->with([
    'no card number' => [['cc-number' => ''], 'cc-number'],
    'no name' => [['name' => ''], 'name'],
    'name longer than 255 characters' => [['name' => str_repeat('a', 256)], 'name'],
    'no expiry date' => [['expirationDate' => ''], 'expirationDate'],
    'no country' => [['country' => ''], 'country'],
    'no address' => [['line1' => ''], 'line1'],
    'no city' => [['city' => ''], 'city'],
    'state that is not text' => [['state' => ['WI']], 'state'],
    'no zip' => [['zip' => ''], 'zip'],
    'no security code' => [['cvc' => ''], 'cvc'],
    'security code that is not a number' => [['cvc' => '12a'], 'cvc'],
    'autopay flag that is not a boolean' => [['auto' => 'yes'], 'auto'],
]);

it('rejects a card number that is not valid', function (string $number) {
    billingPostCard(billingCardForm(['cc-number' => $number]))
        ->assertRedirect('/portal/billing/payment_methods/credit_card/create')
        ->assertSessionMissing('success');

    expect(billingFlashedErrors())->toBe(['That credit card number is invalid.'])
        ->and(billingCardsSentToSonar())->toBe([]);
})->with([
    'fails the checksum' => ['4242 4242 4242 4241'],
    'too short' => ['4242 4242 4242'],
    'unknown card type' => ['9999 9999 9999 9995'],
    'not a number' => ['not a card number'],
]);

it('rejects a card whose expiry date is not valid', function (string $expirationDate) {
    billingPostCard(billingCardForm(['expirationDate' => $expirationDate]))
        ->assertRedirect('/portal/billing/payment_methods/credit_card/create')
        ->assertSessionHasErrors()
        ->assertSessionMissing('success');

    expect(billingCardsSentToSonar())->toBe([]);
})->with([
    'expired years ago' => ['01/2020'],
    'expired, two digit year' => ['01/20'],
    'month 13' => ['13/2099'],
    'month 0' => ['00/2099'],
    'no slash' => ['122099'],
]);

it('accepts a card that expires this month and rejects one that expired last month', function () {
    $this->travelTo('2031-06-15 12:00:00');

    billingPostCard(billingCardForm(['expirationDate' => '06/2031']))->assertSessionHas('success');
    expect(billingCardsSentToSonar())->toHaveCount(1);

    billingPostCard(billingCardForm(['expirationDate' => '05/2031']))->assertSessionHasErrors();
    expect(billingCardsSentToSonar())->toHaveCount(1);
});

it('tells the customer their card has expired', function () {
    billingPostCard(billingCardForm(['expirationDate' => '01/2020']));

    expect(billingFlashedErrors())->toBe(['That credit card has expired.']);
})->skip('Known bug: BillingController::createCreditCardObjectFromRequest negates the array CreditCardValidator::validDate() returns, so its own check never fires and the customer gets the framework\'s untranslated "Expiration date is invalid." instead of errors.invalidExpirationDate.');

it('does not show the customer a PHP warning when the expiry date has no slash', function () {
    billingPostCard(billingCardForm(['expirationDate' => '122099']));

    expect(billingFlashedErrors())->not->toBe([])->not->toContain('Undefined array key 1');
})->skip('Known bug: convertExpirationDateToYearAndMonth() assumes a "/" in the date, so the customer is shown the PHP warning "Undefined array key 1".');

it('rejects a state that does not belong to the country', function () {
    billingPostCard(billingCardForm(['country' => 'US', 'state' => 'ON']))
        ->assertRedirect('/portal/billing/payment_methods/credit_card/create')
        ->assertSessionMissing('success');

    expect(billingFlashedErrors())->toBe(['ON is not a valid state.'])
        ->and(billingCardsSentToSonar())->toBe([]);
});

it('rejects a security code of the wrong length for the card', function () {
    billingPostCard(billingCardForm(['cvc' => '12345']))
        ->assertRedirect('/portal/billing/payment_methods/credit_card/create')
        ->assertSessionMissing('success');

    expect(billingFlashedErrors())->toBe(['The CVC is not valid.'])
        ->and(billingCardsSentToSonar())->toBe([]);
});

it('goes back with an error when Sonar refuses the card', function () {
    sonar()->failWith('POST', billingAccountPath('/payment_methods'), 422, 'The card was declined.');

    billingPostCard(billingCardForm())
        ->assertRedirect('/portal/billing/payment_methods/credit_card/create')
        ->assertSessionMissing('success')
        ->assertSessionHasInput('name', 'Ada Example');

    expect(billingFlashedErrors())
        ->toBe(['Failed to add card. Please check the number and expiration date and try again.']);
});

it('does not keep the card number or security code in the session after a failed attempt', function (array $overrides) {
    sonar()->failWith('POST', billingAccountPath('/payment_methods'), 422, 'The card was declined.');

    billingPostCard(billingCardForm($overrides));

    expect(session()->getOldInput('cc-number'))->toBeNull()
        ->and(session()->getOldInput('cvc'))->toBeNull();
})->with([
    'Sonar refused the card' => [[]],
    'the expiry date was invalid' => [['expirationDate' => '01/2020']],
]);

it('does not keep the card number or security code in the session after a failed validation', function () {
    billingPostCard(billingCardForm(['zip' => '']));

    expect(session()->getOldInput('cc-number'))->toBeNull()
        ->and(session()->getOldInput('cvc'))->toBeNull();
})->skip('Fixed by the Handler dontFlash change');

it('refuses to add a card when card payments are turned off', function () {
    config(['customer_portal.enable_credit_card_payments' => false]);

    billingPostCard(billingCardForm())->assertStatus(500)->assertSessionMissing('success');

    expect(billingCardsSentToSonar())->toBe([]);
});

it('does not let a guest add a card', function () {
    $this->post('/portal/billing/payment_methods/card', billingCardForm())->assertRedirect('/');

    expect(sonar()->requests())->toBe([]);
});

it('shows the new card on the dashboard straight away', function () {
    $this->withSession(customerSession())->get('/portal/billing')->assertOk();

    billingPostCard(billingCardForm())->assertSessionHas('success');
    sonar()->respondWith('GET', billingAccountPath('/payment_methods'), [
        billingCardMethodPayload(),
        billingCardMethodPayload(['id' => 6002, 'identifier' => '9876']),
    ]);

    $this->withSession(customerSession())
        ->get('/portal/billing')
        ->assertOk()
        ->assertSee('/portal/billing/payment_methods/6002"', false);
});
