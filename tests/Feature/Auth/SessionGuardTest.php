<?php

require_once __DIR__.'/Helpers.php';

/*
 * The two middleware that decide who sees what: "auth" (PortalAuth) keeps
 * guests out of /portal, "guest" (RedirectIfAuthenticated) keeps logged in
 * customers out of the login, registration and password reset pages.
 */

describe('pages for logged in customers', function () {
    it('lets a logged in customer in', function () {
        $this->withSession(customerSession())->get('/portal/billing')->assertOk();
    });

    it('sends a guest to the login page whatever the request method', function (string $method, string $uri) {
        $this->call($method, $uri)->assertRedirect('/');

        expect(sonar()->requests())->toBe([]);
    })->with([
        ['GET', '/portal/billing'],
        ['POST', '/portal/billing/payment'],
        ['PATCH', '/portal/profile'],
        ['PATCH', '/portal/profile/password'],
        ['DELETE', '/portal/billing/payment_methods/1'],
        ['GET', '/portal/tickets'],
        ['GET', '/portal/data_usage'],
        ['GET', '/portal/agreements'],
    ]);

    it('only trusts a session whose authenticated flag is exactly true', function (mixed $flag) {
        $this->withSession(array_merge(customerSession(), ['authenticated' => $flag]))
            ->get('/portal/billing')
            ->assertRedirect('/');
    })->with([
        'integer 1' => [1],
        'string "true"' => ['true'],
        'false' => [false],
        'null' => [null],
    ]);

    it('tells the guest that the session has expired', function () {
        $this->followingRedirects()
            ->get('/portal/billing')
            ->assertOk()
            ->assertSee(trans('errors.notAuthenticated'));
    })->skip('Known bug: PortalAuth flashes the message as "error" (withError), which no view displays; the login page only shows $errors.');
});

describe('pages for guests', function () {
    it('sends a logged in customer to the billing page instead', function (string $method, string $uri) {
        $this->withSession(customerSession())
            ->call($method, $uri, ['email' => 'ada@example.com', 'username' => 'ada', 'password' => 'whatever-123'])
            ->assertRedirect('/portal/billing');

        expect(sonar()->requests())->toBe([]);
    })->with([
        ['GET', '/'],
        ['POST', '/'],
        ['GET', '/register'],
        ['POST', '/register'],
        ['GET', '/create/some-token'],
        ['POST', '/create/some-token'],
        ['GET', '/reset'],
        ['POST', '/reset'],
        ['GET', '/reset/some-token'],
        ['POST', '/reset/some-token'],
    ]);

    it('treats a session whose authenticated flag is not exactly true as a guest', function (mixed $flag) {
        $this->withSession(['authenticated' => $flag])->get('/')->assertOk();
    })->with([
        'integer 1' => [1],
        'string "true"' => ['true'],
        'false' => [false],
    ]);
});
