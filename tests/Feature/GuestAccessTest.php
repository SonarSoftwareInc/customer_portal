<?php

it('shows the login page to guests', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('name="username"', false)
        ->assertSee('name="password"', false);
});

it('shows the configured login page message', function () {
    systemSetting(['login_page_message' => 'Scheduled maintenance tonight']);

    $this->get('/')->assertOk()->assertSee('Scheduled maintenance tonight');
});

it('shows the registration and password reset forms to guests', function (string $uri) {
    $this->get($uri)->assertOk();
})->with(['/register', '/reset']);

it('redirects guests away from authenticated pages', function (string $uri) {
    $this->get($uri)->assertRedirect('/');
})->with([
    '/portal/billing',
    '/portal/billing/payment',
    '/portal/profile',
]);

it('sends an authenticated session away from the login page', function () {
    $this->withSession(['authenticated' => true])
        ->get('/')
        ->assertRedirect();
});
