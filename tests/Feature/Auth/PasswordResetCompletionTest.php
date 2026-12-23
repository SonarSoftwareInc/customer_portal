<?php

use App\PasswordReset;
use Tests\Support\SonarApi;

require_once __DIR__.'/Helpers.php';

/*
 * Step two of resetting a password: the contact follows the emailed link and
 * chooses a new password, which the portal saves in Sonar.
 */

beforeEach(function () {
    authPortalSettings();
});

function authPasswordReset(array $attributes = []): PasswordReset
{
    return PasswordReset::create(array_merge([
        'token' => 'reset-token-0123456789abcdefghijk',
        'email' => 'ada@example.com',
        'account_id' => SonarApi::ACCOUNT_ID,
        'contact_id' => SonarApi::CONTACT_ID,
    ], $attributes));
}

function authChoosePassword($test, string $token, array $overrides = [], string $ip = '127.0.0.1')
{
    return $test->from("/reset/$token")
        ->withServerVariables(['REMOTE_ADDR' => $ip])
        ->post("/reset/$token", array_merge([
            'email' => 'ada@example.com',
            'password' => 'analytical-engine-1843',
            'password_confirmation' => 'analytical-engine-1843',
        ], $overrides));
}

function authPasswordUpdateCount(): int
{
    return count(sonar()->requestsTo('PATCH', authContactPath()));
}

describe('the new password form', function () {
    it('is shown for a valid token and posts back to it', function () {
        $reset = authPasswordReset();

        $this->get("/reset/{$reset->token}")
            ->assertOk()
            ->assertSee("/reset/{$reset->token}")
            ->assertSee('name="password_confirmation"', false)
            ->assertDontSee('ada@example.com');
    });

    it('sends an unknown token to the login page', function () {
        authPasswordReset();

        $this->get('/reset/some-other-token')->assertRedirect('/');

        expect(authFlashedErrors())->toBe([trans('errors.resetTokenNotValid')]);
    });

    it('accepts a token for 24 hours', function () {
        $reset = authPasswordReset();

        $this->travel(24 * 60 - 1)->minutes();
        $this->get("/reset/{$reset->token}")->assertOk();

        $this->travel(2)->minutes();
        $this->get("/reset/{$reset->token}")->assertRedirect('/');

        expect(authFlashedErrors())->toBe([trans('errors.resetTokenNotValid')]);
    });
});

describe('choosing a new password', function () {
    beforeEach(function () {
        sonar()->respondWith('PATCH', authContactPath(), ['id' => SonarApi::CONTACT_ID]);
    });

    it('saves only the new password on the contact in Sonar', function () {
        $reset = authPasswordReset();

        authChoosePassword($this, $reset->token);

        expect(sonar()->requestsTo('GET', authContactPath()))->toHaveCount(1)
            ->and(sonar()->requestsTo('PATCH', authContactPath()))->toHaveCount(1)
            ->and(sonar()->requestsTo('PATCH', authContactPath())[0]['body'])
            ->toBe(['password' => 'analytical-engine-1843']);
    });

    it('returns to the login page with a confirmation and without logging in', function () {
        $reset = authPasswordReset();

        authChoosePassword($this, $reset->token)
            ->assertRedirect('/')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', trans('register.passwordReset'))
            ->assertSessionMissing('authenticated');
    });

    it('uses the token up', function () {
        $reset = authPasswordReset();

        authChoosePassword($this, $reset->token);

        expect(PasswordReset::count())->toBe(0);

        $this->get("/reset/{$reset->token}")->assertRedirect('/');
        authChoosePassword($this, $reset->token)->assertRedirect('/reset');

        expect(authPasswordUpdateCount())->toBe(1);
    });

    it('accepts a password of exactly 8 characters', function () {
        $reset = authPasswordReset();

        authChoosePassword($this, $reset->token, ['password' => 'x9!kQ2z#', 'password_confirmation' => 'x9!kQ2z#'])
            ->assertRedirect('/');
    });

    it('matches the email address regardless of case', function () {
        $reset = authPasswordReset(['email' => 'Ada@Example.com']);

        authChoosePassword($this, $reset->token, ['email' => 'ada@example.com'])->assertRedirect('/');

        expect(authPasswordUpdateCount())->toBe(1);
    });
});

describe('when the password cannot be reset', function () {
    it('rejects an email address other than the one the link was sent to', function () {
        $reset = authPasswordReset();

        authChoosePassword($this, $reset->token, ['email' => 'mallory@example.com'])
            ->assertRedirect("/reset/{$reset->token}");

        expect(authFlashedErrors())->toBe([trans('errors.invalidEmailAddress')])
            ->and(sonar()->requests())->toBe([])
            ->and(PasswordReset::count())->toBe(1);
    });

    it('rejects an unknown token', function () {
        authPasswordReset();

        authChoosePassword($this, 'some-other-token')->assertRedirect('/reset');

        expect(authFlashedErrors())->toBe([trans('errors.invalidToken')])
            ->and(sonar()->requests())->toBe([]);
    });

    it('rejects a token older than 24 hours', function () {
        $reset = authPasswordReset();
        $this->travel(24 * 60 + 1)->minutes();

        authChoosePassword($this, $reset->token)->assertRedirect('/reset');

        expect(authFlashedErrors())->toBe([trans('errors.invalidToken')])
            ->and(sonar()->requests())->toBe([]);
    });

    it('rejects incomplete or invalid input before touching Sonar', function (array $input, string $field) {
        $reset = authPasswordReset();

        authChoosePassword($this, $reset->token, $input)
            ->assertRedirect("/reset/{$reset->token}")
            ->assertSessionHasErrors($field);

        expect(sonar()->requests())->toBe([])
            ->and(PasswordReset::count())->toBe(1);
    })->with([
        'no email' => [['email' => ''], 'email'],
        'malformed email' => [['email' => 'not-an-email'], 'email'],
        'no password' => [['password' => '', 'password_confirmation' => ''], 'password'],
        'password is not a string' => [['password' => ['a'], 'password_confirmation' => ['a']], 'password'],
        'password of 7 characters' => [['password' => 'x9!kQ2z', 'password_confirmation' => 'x9!kQ2z'], 'password'],
        'confirmation differs' => [['password_confirmation' => 'analytical-engine-1844'], 'password'],
        'no confirmation' => [['password_confirmation' => ''], 'password'],
    ]);

    it('rejects a password weaker than the portal requires', function () {
        authPortalSettings(['password_strength_required' => 5]);
        $reset = authPasswordReset();

        authChoosePassword($this, $reset->token, ['password' => 'password1', 'password_confirmation' => 'password1'])
            ->assertRedirect("/reset/{$reset->token}");

        expect(authFlashedErrors())->toBe([trans('errors.passwordIsTooWeak')])
            ->and(sonar()->requests())->toBe([])
            ->and(PasswordReset::count())->toBe(1);
    });

    it('does not keep the password in the session after a failure', function () {
        authPortalSettings(['password_strength_required' => 5]);
        $reset = authPasswordReset();

        authChoosePassword($this, $reset->token, ['password' => 'password1', 'password_confirmation' => 'password1'])
            ->assertSessionMissing('_old_input.password')
            ->assertSessionMissing('_old_input.password_confirmation');
    });

    it('says the account could not be found when Sonar no longer has the contact', function () {
        sonar()->failWith('GET', authContactPath(), 404, 'Contact not found.');
        $reset = authPasswordReset();

        authChoosePassword($this, $reset->token)->assertRedirect("/reset/{$reset->token}");

        expect(authFlashedErrors())->toBe([trans('errors.couldNotFindAccount')])
            ->and(authPasswordUpdateCount())->toBe(0)
            ->and(PasswordReset::count())->toBe(1);
    });

    it('rejects a link sent to an address the contact no longer has', function (?string $emailAddress) {
        authContactInSonar(['email_address' => $emailAddress]);
        $reset = authPasswordReset();

        authChoosePassword($this, $reset->token)->assertRedirect('/reset');

        expect(authFlashedErrors())->toBe([trans('errors.invalidToken')])
            ->and(authPasswordUpdateCount())->toBe(0)
            ->and(PasswordReset::count())->toBe(0);
    })->with(['another address' => ['ada.new@example.com'], 'no address' => [null]]);

    it('says the reset failed when Sonar refuses the new password, and keeps the token', function () {
        sonar()->failWith('PATCH', authContactPath(), 422, 'The password is not acceptable.');
        $reset = authPasswordReset();

        authChoosePassword($this, $reset->token)
            ->assertRedirect("/reset/{$reset->token}")
            ->assertSessionMissing('success');

        expect(authFlashedErrors())->toBe([trans('errors.failedToResetPassword')])
            ->and(PasswordReset::count())->toBe(1);
    });
});

describe('new password throttling', function () {
    beforeEach(function () {
        sonar()->respondWith('PATCH', authContactPath(), ['id' => SonarApi::CONTACT_ID]);
    });

    it('locks a link after six wrong email addresses, even for the right one', function () {
        $reset = authPasswordReset();

        for ($attempt = 0; $attempt < 6; $attempt++) {
            authChoosePassword($this, $reset->token, ['email' => "guess$attempt@example.com"]);
        }

        authChoosePassword($this, $reset->token)->assertRedirect("/reset/{$reset->token}");

        expect(authFlashedErrors())->toBe([trans('errors.tooManyFailedPasswordResets')])
            ->and(sonar()->requests())->toBe([])
            ->and(PasswordReset::count())->toBe(1);
    });

    it('still accepts the right email address after five wrong ones', function () {
        $reset = authPasswordReset();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            authChoosePassword($this, $reset->token, ['email' => "guess$attempt@example.com"]);
        }

        authChoosePassword($this, $reset->token)->assertRedirect('/');
    });

    it('lifts the lock two minutes after the first failure', function () {
        $reset = authPasswordReset();

        for ($attempt = 0; $attempt < 6; $attempt++) {
            authChoosePassword($this, $reset->token, ['email' => "guess$attempt@example.com"]);
        }

        $this->travel(121)->seconds();

        authChoosePassword($this, $reset->token)->assertRedirect('/');
    });

    it('does not lock other links or other client addresses', function () {
        $locked = authPasswordReset();
        $other = authPasswordReset([
            'token' => 'another-reset-token-0123456789abc',
            'contact_id' => 2002,
            'email' => 'e2e-registrant@sonar.software',
        ]);

        for ($attempt = 0; $attempt < 6; $attempt++) {
            authChoosePassword($this, $locked->token, ['email' => "guess$attempt@example.com"]);
        }

        authChoosePassword($this, $other->token, ['email' => $other->email])->assertRedirect('/');
        authChoosePassword($this, $locked->token, [], '203.0.113.8')->assertRedirect('/');
    });

    it('counts attempts on a token that does not exist', function () {
        for ($attempt = 0; $attempt < 6; $attempt++) {
            authChoosePassword($this, 'no-such-token')->assertRedirect('/reset');
        }

        authChoosePassword($this, 'no-such-token')->assertRedirect('/reset/no-such-token');

        expect(authFlashedErrors())->toBe([trans('errors.tooManyFailedPasswordResets')]);
    });
});
