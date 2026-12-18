<?php

use Tests\Support\SonarApi;

/*
 * These tests show how to test code that calls Sonar, and guard the fake API
 * the rest of the suite leans on.
 */

it('logs a customer in against the fake Sonar API', function () {
    $this->post('/', ['username' => SonarApi::USERNAME, 'password' => SonarApi::PASSWORD, 'language' => 'en'])
        ->assertRedirect()
        ->assertSessionHas('authenticated', true);

    expect(sonar()->requestsTo('POST', '/customer_portal/auth'))->toHaveCount(1)
        ->and(session('user')->account_id)->toBe(SonarApi::ACCOUNT_ID);
});

it('rejects a login Sonar does not accept', function () {
    $this->from('/')
        ->post('/', ['username' => SonarApi::USERNAME, 'password' => 'not-the-password', 'language' => 'en'])
        ->assertRedirect('/')
        ->assertSessionHasErrors()
        ->assertSessionMissing('authenticated');
});

it('renders the billing page from the default fixtures', function () {
    $this->withSession(customerSession())
        ->get('/portal/billing')
        ->assertOk()
        ->assertSee('$54.99');
});

it('lets a test change what an endpoint returns', function () {
    sonar()->respondWith('GET', '/accounts/'.SonarApi::ACCOUNT_ID.'/billing_details', [
        'balance_due' => 12.5,
        'total_balance' => 12.5,
        'available_funds' => 0,
        'next_bill_date' => null,
        'next_bill_amount' => 0,
        'next_recurring_charge_amount' => 0,
    ]);

    $this->withSession(customerSession())->get('/portal/billing')->assertOk()->assertSee('$12.50');
});

it('lets a test make an endpoint fail', function () {
    sonar()->failWith('GET', '/accounts/'.SonarApi::ACCOUNT_ID.'/billing_details');

    $this->withSession(customerSession())->get('/portal/billing')->assertStatus(500);
});

it('forgets the changes of the previous test', function () {
    expect(sonar()->requests())->toBe([]);

    $this->withSession(customerSession())->get('/portal/billing')->assertOk()->assertSee('$54.99');
});
