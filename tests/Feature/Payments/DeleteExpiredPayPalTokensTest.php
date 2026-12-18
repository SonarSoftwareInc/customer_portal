<?php

use App\PaypalTemporaryToken;

/*
 * sonar:deleteexpiredtokens and the temporary tokens of PayPal payments the
 * customer never came back from. The other tokens the command deletes are
 * covered in tests/Feature/Auth/DeleteExpiredTokensTest.php.
 */

it('deletes PayPal temporary tokens older than 24 hours and keeps newer ones', function () {
    PaypalTemporaryToken::create(['account_id' => 1001, 'token' => 'paypal-expired']);
    $this->travel(2)->hours();
    PaypalTemporaryToken::create(['account_id' => 1001, 'token' => 'paypal-fresh']);
    $this->travel(22 * 60 + 1)->minutes();

    $this->artisan('sonar:deleteexpiredtokens')
        ->expectsOutput('Tokens deleted.')
        ->assertSuccessful();

    expect(PaypalTemporaryToken::pluck('token')->all())->toBe(['paypal-fresh']);
});
