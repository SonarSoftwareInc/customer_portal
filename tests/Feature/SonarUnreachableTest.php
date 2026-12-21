<?php

use SonarSoftware\CustomerPortalFramework\Exceptions\ApiException;
use Tests\Support\SonarApi;

/*
 * What the portal does when it cannot connect to Sonar at all: Sonar is down,
 * its address does not resolve, or the request times out. The framework package
 * has to report that as its ApiException, which is what the portal's error
 * handling catches. Before customer_portal_framework 2.0.7 it died with a fatal
 * Error instead, which nothing catches, so every one of these was a 500 page.
 */

beforeEach(function () {
    $this->sonarUrl = (string) getenv('SONAR_URL');
    // Nothing listens on the discard port, so the connection is refused at once.
    putenv('SONAR_URL=http://127.0.0.1:9');
});

afterEach(function () {
    putenv('SONAR_URL='.$this->sonarUrl);
});

it('tells a customer the login failed', function () {
    $this->from('/')
        ->post('/', ['username' => SonarApi::USERNAME, 'password' => SonarApi::PASSWORD, 'language' => 'en'])
        ->assertRedirect('/')
        ->assertSessionHasErrors()
        ->assertSessionMissing('authenticated');

    expect(session('errors')->all())->toBe([__('errors.loginFailed')]);
});

it('tells a customer an invoice could not be downloaded', function () {
    $this->withSession(customerSession())
        ->from('/portal/billing')
        ->get('/portal/billing/invoices/3001')
        ->assertRedirect('/portal/billing');

    expect(session('errors')->all())->toBe([__('errors.failedToDownloadInvoice')]);
});

it('reports the failure as the exception the portal handles', function () {
    $this->withoutExceptionHandling();

    expect(fn () => $this->withSession(customerSession())->get('/portal/billing'))
        ->toThrow(ApiException::class, 'The Sonar API could not be reached.');
});

it('reaches Sonar again once it is back', function () {
    putenv('SONAR_URL='.$this->sonarUrl);

    $this->withSession(customerSession())->get('/portal/billing')->assertOk();
});
