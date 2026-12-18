<?php

use App\CreationToken;
use App\GoCardlessToken;
use App\PasswordReset;

it('deletes creation, password reset and GoCardless tokens older than 24 hours and keeps newer ones', function () {
    $tokens = fn (string $name) => [
        CreationToken::create(['token' => "creation-$name", 'email' => 'ada@example.com', 'account_id' => 1, 'contact_id' => 1]),
        PasswordReset::create(['token' => "reset-$name", 'email' => 'ada@example.com', 'account_id' => 1, 'contact_id' => 1]),
        GoCardlessToken::create(['token' => "gocardless-$name", 'account_id' => 1, 'redirect_flow_id' => "RE-$name"]),
    ];

    $tokens('expired');
    $this->travel(2)->hours();
    $tokens('fresh');
    $this->travel(22 * 60 + 1)->minutes();

    $this->artisan('sonar:deleteexpiredtokens')
        ->expectsOutput('Tokens deleted.')
        ->assertSuccessful();

    expect(CreationToken::pluck('token')->all())->toBe(['creation-fresh'])
        ->and(PasswordReset::pluck('token')->all())->toBe(['reset-fresh'])
        ->and(GoCardlessToken::pluck('token')->all())->toBe(['gocardless-fresh']);
});

it('measures the age of a token from its last renewal', function () {
    $token = CreationToken::create(['token' => 'first', 'email' => 'ada@example.com', 'account_id' => 1, 'contact_id' => 1]);

    $this->travel(23)->hours();
    $token->update(['token' => 'renewed']);
    $this->travel(2)->hours();

    $this->artisan('sonar:deleteexpiredtokens')->assertSuccessful();

    expect(CreationToken::pluck('token')->all())->toBe(['renewed']);
});

it('succeeds when there is nothing to delete', function () {
    $this->artisan('sonar:deleteexpiredtokens')->expectsOutput('Tokens deleted.')->assertSuccessful();
});
