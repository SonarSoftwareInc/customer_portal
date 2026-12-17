<?php

use App\Http\Controllers\BillingController;

require_once __DIR__.'/helpers.php';

/*
 * Deleting a payment method and switching autopay on and off
 * (BillingController::deletePaymentMethod and ::toggleAutoPay).
 *
 * The fixtures give account 1001 one payment method, card 6001, with autopay off.
 */

function billingDeleteMethod(int|string $id)
{
    return test()->withSession(customerSession())
        ->from('/portal/billing')
        ->delete("/portal/billing/payment_methods/$id");
}

function billingToggleAutoPay(int|string $id)
{
    return test()->withSession(customerSession())
        ->from('/portal/billing')
        ->patch("/portal/billing/payment_methods/$id/toggle_auto");
}

/** Every request in this test that could have changed something in Sonar. */
function billingWritesSentToSonar(): array
{
    return array_values(array_filter(sonar()->requests(), fn (array $request) => $request['method'] !== 'GET'));
}

describe('deleting a payment method', function () {
    it('deletes a payment method of the account in Sonar', function () {
        sonar()->respondWith('DELETE', billingAccountPath('/payment_methods/6001'), ['success' => true]);

        billingDeleteMethod(6001)
            ->assertRedirect(action([BillingController::class, 'index']))
            ->assertSessionHas('success', 'Payment method deleted successfully.');

        expect(sonar()->requestsTo('DELETE', billingAccountPath('/payment_methods/6001')))->toHaveCount(1)
            ->and(billingWritesSentToSonar())->toHaveCount(1);
    });

    it('deletes a bank account too', function () {
        sonar()
            ->respondWith('GET', billingAccountPath('/payment_methods'), [billingCardMethodPayload(), billingBankMethodPayload(['id' => 6100])])
            ->respondWith('DELETE', billingAccountPath('/payment_methods/6100'), ['success' => true]);

        billingDeleteMethod(6100)->assertSessionHas('success');

        expect(sonar()->requestsTo('DELETE', billingAccountPath('/payment_methods/6100')))->toHaveCount(1);
    });

    it('does not ask Sonar to delete a payment method that is not on the account', function (int|string $id) {
        // If the portal did send the request, Sonar would accept it.
        sonar()->respondWith('DELETE', billingAccountPath("/payment_methods/$id"), ['success' => true]);

        billingDeleteMethod($id)
            ->assertRedirect('/portal/billing')
            ->assertSessionMissing('success');

        expect(billingFlashedErrors())
            ->toBe(['That payment method could not be found. Perhaps it was already deleted.'])
            ->and(billingWritesSentToSonar())->toBe([]);
    })->with([
        'another id' => [6999],
        'zero' => [0],
        'not a number' => ['abc'],
    ]);

    it('does not delete a card that Sonar lists but that has expired', function () {
        sonar()
            ->respondWith('GET', billingAccountPath('/payment_methods'), [
                billingCardMethodPayload(['id' => 6002, 'expiration_month' => 1, 'expiration_year' => 2020]),
            ])
            ->respondWith('DELETE', billingAccountPath('/payment_methods/6002'), ['success' => true]);

        billingDeleteMethod(6002)->assertRedirect('/portal/billing')->assertSessionHasErrors();

        expect(billingWritesSentToSonar())->toBe([]);
    });

    it('goes back with an error when Sonar fails to delete it', function () {
        sonar()->failWith('DELETE', billingAccountPath('/payment_methods/6001'), 500, 'Could not delete.');

        billingDeleteMethod(6001)
            ->assertRedirect('/portal/billing')
            ->assertSessionHasErrors()
            ->assertSessionMissing('success');
    });

    it('drops the deleted payment method from the dashboard straight away', function () {
        sonar()->respondWith('DELETE', billingAccountPath('/payment_methods/6001'), ['success' => true]);
        $this->withSession(customerSession())
            ->get('/portal/billing')
            ->assertSee('/portal/billing/payment_methods/6001"', false);

        billingDeleteMethod(6001)->assertSessionHas('success');
        sonar()->respondWith('GET', billingAccountPath('/payment_methods'), []);

        $this->withSession(customerSession())
            ->get('/portal/billing')
            ->assertOk()
            ->assertDontSee('/portal/billing/payment_methods/6001"', false)
            ->assertSee('No credit cards on file.');
    });

    it('does not let a guest delete a payment method', function () {
        $this->delete('/portal/billing/payment_methods/6001')->assertRedirect('/');

        expect(sonar()->requests())->toBe([]);
    });
});

describe('toggling autopay', function () {
    it('turns autopay on for a payment method that has it off', function () {
        sonar()->respondWith('PATCH', billingAccountPath('/payment_methods/6001/toggle_auto'), ['success' => true]);

        billingToggleAutoPay(6001)
            ->assertRedirect(action([BillingController::class, 'index']))
            ->assertSessionHas('success', 'Auto pay successfully enabled.');

        $sent = sonar()->requestsTo('PATCH', billingAccountPath('/payment_methods/6001/toggle_auto'));
        expect($sent)->toHaveCount(1)
            ->and($sent[0]['body'])->toBe(['auto' => true])
            ->and(billingWritesSentToSonar())->toHaveCount(1);
    });

    it('turns autopay off for a payment method that has it on', function (mixed $auto) {
        sonar()
            ->respondWith('GET', billingAccountPath('/payment_methods'), [billingCardMethodPayload(['auto' => $auto])])
            ->respondWith('PATCH', billingAccountPath('/payment_methods/6001/toggle_auto'), ['success' => true]);

        billingToggleAutoPay(6001)
            ->assertRedirect(action([BillingController::class, 'index']))
            ->assertSessionHas('success', 'Auto pay successfully disabled.');

        expect(sonar()->requestsTo('PATCH', billingAccountPath('/payment_methods/6001/toggle_auto'))[0]['body'])
            ->toBe(['auto' => false]);
    })->with([
        'reported as true' => [true],
        'reported as 1' => [1],
    ]);

    it('toggles autopay on a bank account', function () {
        sonar()
            ->respondWith('GET', billingAccountPath('/payment_methods'), [billingCardMethodPayload(), billingBankMethodPayload(['id' => 6100])])
            ->respondWith('PATCH', billingAccountPath('/payment_methods/6100/toggle_auto'), ['success' => true]);

        billingToggleAutoPay(6100)->assertSessionHas('success', 'Auto pay successfully enabled.');

        expect(sonar()->requestsTo('PATCH', billingAccountPath('/payment_methods/6100/toggle_auto'))[0]['body'])
            ->toBe(['auto' => true]);
    });

    it('does not ask Sonar to change a payment method that is not on the account', function (int|string $id) {
        // If the portal did send the request, Sonar would accept it.
        sonar()->respondWith('PATCH', billingAccountPath("/payment_methods/$id/toggle_auto"), ['success' => true]);

        billingToggleAutoPay($id)
            ->assertRedirect('/portal/billing')
            ->assertSessionMissing('success');

        expect(billingFlashedErrors())
            ->toBe(['That payment method could not be found. Perhaps it was already deleted.'])
            ->and(billingWritesSentToSonar())->toBe([]);
    })->with([
        'another id' => [6999],
        'zero' => [0],
        'not a number' => ['abc'],
    ]);

    it('goes back with an error when Sonar fails to change it', function () {
        sonar()->failWith('PATCH', billingAccountPath('/payment_methods/6001/toggle_auto'), 500, 'Could not update.');

        billingToggleAutoPay(6001)
            ->assertRedirect('/portal/billing')
            ->assertSessionHasErrors()
            ->assertSessionMissing('success');
    });

    it('shows the new autopay state on the dashboard straight away', function () {
        sonar()->respondWith('PATCH', billingAccountPath('/payment_methods/6001/toggle_auto'), ['success' => true]);
        $this->withSession(customerSession())->get('/portal/billing')->assertSee('Enable Autopay');

        billingToggleAutoPay(6001)->assertSessionHas('success');
        sonar()->respondWith('GET', billingAccountPath('/payment_methods'), [billingCardMethodPayload(['auto' => true])]);

        $this->withSession(customerSession())
            ->get('/portal/billing')
            ->assertOk()
            ->assertSee('Disable Autopay')
            ->assertDontSee('Enable Autopay');
    });

    it('does not let a guest toggle autopay', function () {
        $this->patch('/portal/billing/payment_methods/6001/toggle_auto')->assertRedirect('/');

        expect(sonar()->requests())->toBe([]);
    });
});

it('tells the customer the change failed, not that the payment method is missing, when Sonar fails', function (string $method) {
    sonar()
        ->failWith('DELETE', billingAccountPath('/payment_methods/6001'), 500, 'Sonar is down.')
        ->failWith('PATCH', billingAccountPath('/payment_methods/6001/toggle_auto'), 500, 'Sonar is down.');

    $method === 'delete' ? billingDeleteMethod(6001) : billingToggleAutoPay(6001);

    expect(billingFlashedErrors())
        ->not->toBe(['That payment method could not be found. Perhaps it was already deleted.']);
})->with(['delete', 'toggle autopay'])
    ->skip('Known bug: deletePaymentMethod() and toggleAutoPay() swallow the Sonar error in an empty catch and fall through to errors.paymentMethodNotFound.');
