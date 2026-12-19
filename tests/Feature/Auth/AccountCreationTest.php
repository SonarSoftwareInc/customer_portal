<?php

use App\CreationToken;
use Tests\Support\SonarApi;

require_once __DIR__.'/Helpers.php';

/*
 * Step two of creating a portal login: the contact follows the emailed link
 * and chooses a username and password, which the portal saves in Sonar.
 */

beforeEach(function () {
    authPortalSettings();
    authContactInSonar(['username' => null]);
});

function authCreationToken(array $attributes = []): CreationToken
{
    return CreationToken::create(array_merge([
        'token' => 'creation-token-0123456789abcdefgh',
        'email' => 'ada@example.com',
        'account_id' => SonarApi::ACCOUNT_ID,
        'contact_id' => SonarApi::CONTACT_ID,
    ], $attributes));
}

function authCreateAccount($test, string $token, array $overrides = [], string $ip = '127.0.0.1')
{
    return $test->from("/create/$token")
        ->withServerVariables(['REMOTE_ADDR' => $ip])
        ->post("/create/$token", array_merge([
            'email' => 'ada@example.com',
            'username' => 'ada.lovelace',
            'password' => 'analytical-engine-1843',
            'password_confirmation' => 'analytical-engine-1843',
        ], $overrides));
}

function authContactUpdateCount(): int
{
    return count(sonar()->requestsTo('PATCH', authContactPath()));
}

describe('the account creation form', function () {
    it('is shown for a valid token and posts back to it', function () {
        $token = authCreationToken();

        $this->get("/create/{$token->token}")
            ->assertOk()
            ->assertSee("/create/{$token->token}")
            ->assertSee('name="username"', false)
            ->assertSee('name="password_confirmation"', false);
    });

    it('does not fill in the email address of the contact', function () {
        $token = authCreationToken();

        $this->get("/create/{$token->token}")->assertOk()->assertDontSee('ada@example.com');
    });

    it('sends an unknown token back to the registration form', function () {
        authCreationToken();

        $this->get('/create/some-other-token')->assertRedirect('/register');

        expect(authFlashedErrors())->toBe([trans('errors.invalidToken')]);
    });

    it('accepts a token for 24 hours', function () {
        $token = authCreationToken();

        $this->travel(24 * 60 - 1)->minutes();
        $this->get("/create/{$token->token}")->assertOk();

        $this->travel(2)->minutes();
        $this->get("/create/{$token->token}")->assertRedirect('/register');

        expect(authFlashedErrors())->toBe([trans('errors.invalidToken')]);
    });
});

describe('creating the account', function () {
    it('saves the username and password on the contact in Sonar', function () {
        sonar()->respondWith('PATCH', authContactPath(), ['id' => SonarApi::CONTACT_ID]);
        $token = authCreationToken();

        authCreateAccount($this, $token->token);

        expect(sonar()->requestsTo('PATCH', authContactPath()))->toHaveCount(1)
            ->and(sonar()->requestsTo('PATCH', authContactPath())[0]['body'])
            ->toBe(['username' => 'ada.lovelace', 'password' => 'analytical-engine-1843']);
    });

    it('returns to the login page with a confirmation and without logging in', function () {
        sonar()->respondWith('PATCH', authContactPath(), ['id' => SonarApi::CONTACT_ID]);
        $token = authCreationToken();

        authCreateAccount($this, $token->token)
            ->assertRedirect('/')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', trans('register.accountCreated'))
            ->assertSessionMissing('authenticated');
    });

    it('uses the token up', function () {
        sonar()->respondWith('PATCH', authContactPath(), ['id' => SonarApi::CONTACT_ID]);
        $token = authCreationToken();

        authCreateAccount($this, $token->token);

        expect(CreationToken::count())->toBe(0);

        $this->get("/create/{$token->token}")->assertRedirect('/register');
        authCreateAccount($this, $token->token)->assertRedirect('/register');

        expect(authContactUpdateCount())->toBe(1);
    });

    it('updates the contact the token belongs to', function () {
        sonar()->respondWith('GET', '/accounts/1002/contacts/2002', ['id' => 2002, 'username' => null, 'email_address' => 'ada@example.com']);
        sonar()->respondWith('PATCH', '/accounts/1002/contacts/2002', ['id' => 2002]);
        $token = authCreationToken(['account_id' => 1002, 'contact_id' => 2002]);

        authCreateAccount($this, $token->token)->assertRedirect('/');

        expect(sonar()->requestsTo('PATCH', '/accounts/1002/contacts/2002'))->toHaveCount(1)
            ->and(authContactUpdateCount())->toBe(0);
    });

    it('matches the email address regardless of case and surrounding spaces', function (string $email) {
        sonar()->respondWith('PATCH', authContactPath(), ['id' => SonarApi::CONTACT_ID]);
        $token = authCreationToken();

        authCreateAccount($this, $token->token, ['email' => $email])->assertRedirect('/');

        expect(authContactUpdateCount())->toBe(1);
    })->with(['ADA@Example.COM', '  ada@example.com ']);
});

describe('when the account cannot be created', function () {
    it('rejects an email address other than the one the link was sent to', function () {
        $token = authCreationToken();

        authCreateAccount($this, $token->token, ['email' => 'mallory@example.com'])
            ->assertRedirect("/create/{$token->token}")
            ->assertSessionHasInput('username', 'ada.lovelace');

        expect(authFlashedErrors())->toBe([trans('errors.invalidEmailAddress')])
            ->and(authContactUpdateCount())->toBe(0)
            ->and(CreationToken::count())->toBe(1);
    });

    it('rejects an unknown token', function () {
        authCreationToken();

        authCreateAccount($this, 'some-other-token')->assertRedirect('/register');

        expect(authFlashedErrors())->toBe([trans('errors.invalidToken')])
            ->and(authContactUpdateCount())->toBe(0);
    });

    it('rejects a token older than 24 hours', function () {
        $token = authCreationToken();
        $this->travel(24 * 60 + 1)->minutes();

        authCreateAccount($this, $token->token)->assertRedirect('/register');

        expect(authFlashedErrors())->toBe([trans('errors.invalidToken')])
            ->and(authContactUpdateCount())->toBe(0);
    });

    it('rejects incomplete or invalid input before touching Sonar', function (array $input, string $field) {
        $token = authCreationToken();

        authCreateAccount($this, $token->token, $input)
            ->assertRedirect("/create/{$token->token}")
            ->assertSessionHasErrors($field);

        expect(authContactUpdateCount())->toBe(0)
            ->and(CreationToken::count())->toBe(1);
    })->with([
        'no email' => [['email' => ''], 'email'],
        'malformed email' => [['email' => 'not-an-email'], 'email'],
        'no username' => [['username' => ''], 'username'],
        'username is not a string' => [['username' => ['a']], 'username'],
        'no password' => [['password' => '', 'password_confirmation' => ''], 'password'],
        'password of 7 characters' => [['password' => 'x9!kQ2z', 'password_confirmation' => 'x9!kQ2z'], 'password'],
        'confirmation differs' => [['password_confirmation' => 'analytical-engine-1844'], 'password'],
        'no confirmation' => [['password_confirmation' => ''], 'password'],
    ]);

    it('accepts a password of exactly 8 characters', function () {
        sonar()->respondWith('PATCH', authContactPath(), ['id' => SonarApi::CONTACT_ID]);
        $token = authCreationToken();

        authCreateAccount($this, $token->token, ['password' => 'x9!kQ2z#', 'password_confirmation' => 'x9!kQ2z#'])
            ->assertRedirect('/');
    });

    it('rejects a password weaker than the portal requires', function () {
        authPortalSettings(['password_strength_required' => 5]);
        $token = authCreationToken();

        authCreateAccount($this, $token->token, ['password' => 'password1', 'password_confirmation' => 'password1'])
            ->assertRedirect("/create/{$token->token}")
            ->assertSessionHasInput('username', 'ada.lovelace');

        expect(authFlashedErrors())->toBe([trans('errors.passwordIsTooWeak')])
            ->and(authContactUpdateCount())->toBe(0)
            ->and(CreationToken::count())->toBe(1);
    });

    it('accepts any password on a portal whose settings were never saved', function () {
        App\SystemSetting::query()->delete();
        sonar()->respondWith('PATCH', authContactPath(), ['id' => SonarApi::CONTACT_ID]);
        $token = authCreationToken();

        authCreateAccount($this, $token->token, ['password' => 'password1', 'password_confirmation' => 'password1'])
            ->assertRedirect('/')
            ->assertSessionHasNoErrors();

        expect(authContactUpdateCount())->toBe(1);
    });

    it('accepts a strong password when the portal requires the highest strength', function () {
        authPortalSettings(['password_strength_required' => 5]);
        sonar()->respondWith('PATCH', authContactPath(), ['id' => SonarApi::CONTACT_ID]);
        $token = authCreationToken();

        authCreateAccount($this, $token->token)->assertRedirect('/');
    });

    it('rejects a link sent before the contact changed in Sonar', function (array $contact) {
        authContactInSonar($contact);
        $token = authCreationToken();

        authCreateAccount($this, $token->token)->assertRedirect('/register');

        expect(authFlashedErrors())->toBe([trans('errors.invalidToken')])
            ->and(authContactUpdateCount())->toBe(0)
            ->and(CreationToken::count())->toBe(0);
    })->with([
        'it has a login now' => [['username' => 'ada.from.the.office']],
        'it has another email address' => [['username' => null, 'email_address' => 'ada.new@example.com']],
        'it has no email address' => [['username' => null, 'email_address' => null]],
    ]);

    it('says the account could not be found when Sonar does not return the contact, and keeps the token', function () {
        sonar()->failWith('GET', authContactPath(), 404, 'Contact not found.');
        $token = authCreationToken();

        authCreateAccount($this, $token->token)
            ->assertRedirect("/create/{$token->token}")
            ->assertSessionHasInput('username', 'ada.lovelace');

        expect(authFlashedErrors())->toBe([trans('errors.couldNotFindAccount')])
            ->and(authContactUpdateCount())->toBe(0)
            ->and(CreationToken::count())->toBe(1);
    });

    it('shows the reason Sonar gives for refusing, and keeps the token', function () {
        sonar()->failWith('PATCH', authContactPath(), 422, 'The username has already been taken.');
        $token = authCreationToken();

        authCreateAccount($this, $token->token)
            ->assertRedirect("/create/{$token->token}")
            ->assertSessionHasInput('username', 'ada.lovelace')
            ->assertSessionMissing('success');

        expect(authFlashedErrors())->toBe(['The username has already been taken.'])
            ->and(CreationToken::count())->toBe(1);
    });

    it('does not keep the password in the session after a failure', function () {
        sonar()->failWith('PATCH', authContactPath(), 422, 'The username has already been taken.');
        $token = authCreationToken();

        authCreateAccount($this, $token->token)
            ->assertSessionMissing('_old_input.password')
            ->assertSessionMissing('_old_input.password_confirmation');
    });
});

describe('account creation throttling', function () {
    it('locks a link after eleven wrong email addresses, even for the right one', function () {
        sonar()->respondWith('PATCH', authContactPath(), ['id' => SonarApi::CONTACT_ID]);
        $token = authCreationToken();

        for ($attempt = 0; $attempt < 11; $attempt++) {
            authCreateAccount($this, $token->token, ['email' => "guess$attempt@example.com"]);
        }

        authCreateAccount($this, $token->token)->assertRedirect("/create/{$token->token}");

        expect(authFlashedErrors())->toBe([trans('errors.tooManyFailedCreationAttempts')])
            ->and(authContactUpdateCount())->toBe(0)
            ->and(CreationToken::count())->toBe(1);
    });

    it('still accepts the right email address after ten wrong ones', function () {
        sonar()->respondWith('PATCH', authContactPath(), ['id' => SonarApi::CONTACT_ID]);
        $token = authCreationToken();

        for ($attempt = 0; $attempt < 10; $attempt++) {
            authCreateAccount($this, $token->token, ['email' => "guess$attempt@example.com"]);
        }

        authCreateAccount($this, $token->token)->assertRedirect('/');
    });

    it('lifts the lock two minutes after the first failure', function () {
        sonar()->respondWith('PATCH', authContactPath(), ['id' => SonarApi::CONTACT_ID]);
        $token = authCreationToken();

        for ($attempt = 0; $attempt < 11; $attempt++) {
            authCreateAccount($this, $token->token, ['email' => "guess$attempt@example.com"]);
        }

        $this->travel(121)->seconds();

        authCreateAccount($this, $token->token)->assertRedirect('/');
    });

    it('does not lock other links or other client addresses', function () {
        sonar()->respondWith('PATCH', authContactPath(), ['id' => SonarApi::CONTACT_ID]);
        $locked = authCreationToken();
        $other = authCreationToken(['token' => 'another-creation-token-0123456789']);

        for ($attempt = 0; $attempt < 11; $attempt++) {
            authCreateAccount($this, $locked->token, ['email' => "guess$attempt@example.com"]);
        }

        authCreateAccount($this, $other->token)->assertRedirect('/');
        authCreateAccount($this, $locked->token, [], '203.0.113.8')->assertRedirect('/');
    });

    it('counts attempts on a token that does not exist', function () {
        for ($attempt = 0; $attempt < 11; $attempt++) {
            authCreateAccount($this, 'no-such-token')->assertRedirect('/register');
        }

        authCreateAccount($this, 'no-such-token')->assertRedirect('/create/no-such-token');

        expect(authFlashedErrors())->toBe([trans('errors.tooManyFailedCreationAttempts')]);
    });

    it('does not count a weak password or a refusal by Sonar as a failed attempt', function () {
        authPortalSettings(['password_strength_required' => 5]);
        sonar()->failWith('PATCH', authContactPath(), 422, 'The username has already been taken.');
        $token = authCreationToken();

        for ($attempt = 0; $attempt < 6; $attempt++) {
            authCreateAccount($this, $token->token, ['password' => 'password1', 'password_confirmation' => 'password1']);
            authCreateAccount($this, $token->token);
        }

        sonar()->respondWith('PATCH', authContactPath(), ['id' => SonarApi::CONTACT_ID]);

        authCreateAccount($this, $token->token)->assertRedirect('/');
    });
});
