<?php

use Illuminate\Support\Facades\Exceptions;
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

it('shows a logged in customer the login page with an error', function (string $page) {
    Exceptions::fake();

    $this->withSession(customerSession())
        ->followingRedirects()
        ->get($page)
        ->assertOk()
        ->assertSee('name="password"', false)
        ->assertSee(__('errors.unexpectedError'));

    Exceptions::assertReported(fn (ApiException $e) => $e->getMessage() === 'The Sonar API could not be reached.');
})->with(['/portal/billing', '/portal/billing/invoices/3001']);

it('answers a script with an error status instead of the login page', function (string $path) {
    $this->withSession(customerSession())
        ->get($path, ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => '*/*'])
        ->assertStatus(503)
        ->assertExactJson(['error' => __('errors.unexpectedError')])
        ->assertSessionHas('authenticated', true);
})->with(['/portal/billing/stripe/pm_456', '/portal/billing/subdivisions/US']);

it('gives up on a Sonar that accepts the connection but does not answer', function () {
    config(['services.sonar.timeout' => 1]);
    $silent = stream_socket_server('tcp://127.0.0.1:0');
    putenv('SONAR_URL=http://'.stream_socket_get_name($silent, false));
    $started = microtime(true);

    $this->withSession(customerSession())->get('/portal/profile')->assertRedirect('/');

    expect(session('errors')->all())->toBe([__('errors.unexpectedError')])
        ->and(microtime(true) - $started)->toBeLessThan(5);
    fclose($silent);
});

it('lets the customer carry on without logging in again once Sonar is back', function () {
    $this->withSession(customerSession())->get('/portal/billing')->assertRedirect('/');

    putenv('SONAR_URL='.$this->sonarUrl);

    $this->get('/portal/billing')->assertOk();
});

it('tells the customer their request failed when Sonar is back before the login page opens', function () {
    Exceptions::fake();
    $this->withSession(customerSession())
        ->patch('/portal/profile', ['name' => 'Ada Lovelace', 'email_address' => 'ada@example.com'])
        ->assertRedirect('/');

    putenv('SONAR_URL='.$this->sonarUrl);

    $this->get('/')->assertRedirect('/portal/billing');
    $this->get('/portal/billing')->assertOk()->assertSee(__('errors.unexpectedError'));
});
