<?php

use App\ContactCredentialVersion;
use App\PasswordReset;
use Illuminate\Support\Facades\DB;
use Tests\Support\SonarApi;

require_once __DIR__.'/Helpers.php';

/*
 * Once a contact's password changes, from the profile page or through a reset
 * link, every other session of that contact is sent back to the login page on
 * its next request. The session that changed the password stays logged in.
 */

const AUTH_NEW_PASSWORD = 'vexing-Quartz-lantern-73-orbit';

beforeEach(function () {
    authPortalSettings();
    sonar()->respondWith('PATCH', authContactPath(), ['id' => SonarApi::CONTACT_ID]);
});

/**
 * Log in through the login form in a fresh session and return that session,
 * so a test can come back to it later as a second browser would.
 */
function authLogInNewSession($test): array
{
    $test->flushSession();
    $test->post('/', ['username' => SonarApi::USERNAME, 'password' => SonarApi::PASSWORD])
        ->assertRedirect(authBillingUrl());

    return session()->all();
}

/**
 * Continue in a session returned by authLogInNewSession().
 */
function authResumeSession($test, array $session)
{
    $test->flushSession();

    return $test->withSession($session);
}

function authChangePasswordFromProfile($test, array $overrides = [])
{
    return $test->from('/portal/profile')->patch('/portal/profile/password', array_merge([
        'current_password' => SonarApi::PASSWORD,
        'new_password' => AUTH_NEW_PASSWORD,
        'new_password_confirmation' => AUTH_NEW_PASSWORD,
    ], $overrides));
}

function authResetPasswordAsGuest($test)
{
    $reset = PasswordReset::create([
        'token' => 'reset-token-0123456789abcdefghijk',
        'email' => 'ada@example.com',
        'account_id' => SonarApi::ACCOUNT_ID,
        'contact_id' => SonarApi::CONTACT_ID,
    ]);

    $test->flushSession();

    return $test->from("/reset/{$reset->token}")->post("/reset/{$reset->token}", [
        'email' => 'ada@example.com',
        'password' => AUTH_NEW_PASSWORD,
        'password_confirmation' => AUTH_NEW_PASSWORD,
    ]);
}

/**
 * Run $callback once, just before the login reads the contact's version, which
 * is after Sonar has accepted the password. This is where a password change
 * made in another browser at the same moment would land.
 */
function authWhenLoginReadsTheVersion(callable $callback): void
{
    $done = false;
    DB::connection()->beforeExecuting(function (string $query) use (&$done, $callback) {
        if ($done || ! str_starts_with($query, 'select "version" from "contact_credential_versions" where')) {
            return;
        }
        $done = true;
        $callback();
    });
}

describe('changing the password from the profile page', function () {
    it('logs out the other sessions of the contact', function () {
        $other = authLogInNewSession($this);
        authLogInNewSession($this);

        authChangePasswordFromProfile($this)->assertRedirect('/portal/profile')->assertSessionHasNoErrors();

        authResumeSession($this, $other)->get('/portal/billing')
            ->assertRedirect('/')
            ->assertSessionMissing('authenticated')
            ->assertSessionMissing('user');
    });

    it('keeps the session that changed the password logged in', function () {
        authLogInNewSession($this);

        authChangePasswordFromProfile($this)->assertRedirect('/portal/profile');

        $this->get('/portal/billing')->assertOk();
    });

    it('shows the logged out session the login page with a message', function () {
        $other = authLogInNewSession($this);
        authLogInNewSession($this);
        authChangePasswordFromProfile($this);

        authResumeSession($this, $other)->followingRedirects()->get('/portal/billing')
            ->assertOk()
            ->assertSee(trans('errors.notAuthenticated'));
    });

    it('logs out the other sessions again on a later change', function () {
        authLogInNewSession($this);
        authChangePasswordFromProfile($this);
        $other = authLogInNewSession($this);
        authLogInNewSession($this);

        authChangePasswordFromProfile($this)->assertSessionHasNoErrors();

        expect(ContactCredentialVersion::current(SonarApi::CONTACT_ID))->toBe(2);
        authResumeSession($this, $other)->get('/portal/billing')->assertRedirect('/');
    });

    it('lets the contact log in again afterwards', function () {
        authLogInNewSession($this);
        authChangePasswordFromProfile($this);

        authLogInNewSession($this);

        $this->get('/portal/billing')->assertOk();
    });

    it('leaves the sessions of other contacts alone', function () {
        authLogInNewSession($this);
        authChangePasswordFromProfile($this);

        authResumeSession($this, customerSession(['contact_id' => SonarApi::CONTACT_ID + 1]))
            ->get('/portal/billing')
            ->assertOk();
    });

    it('leaves the other sessions alone when the current password is wrong', function () {
        $other = authLogInNewSession($this);
        authLogInNewSession($this);

        authChangePasswordFromProfile($this, ['current_password' => 'not-my-password'])
            ->assertSessionHasErrors();

        authResumeSession($this, $other)->get('/portal/billing')->assertOk();
    });

    it('leaves the other sessions alone when Sonar does not save the password', function () {
        sonar()->failWith('PATCH', authContactPath(), 500, 'Sonar is down.');
        $other = authLogInNewSession($this);
        authLogInNewSession($this);

        authChangePasswordFromProfile($this)->assertSessionHasErrors();

        authResumeSession($this, $other)->get('/portal/billing')->assertOk();
    });
});

describe('resetting the password through a reset link', function () {
    it('logs out every session of the contact', function () {
        $first = authLogInNewSession($this);
        $second = authLogInNewSession($this);

        authResetPasswordAsGuest($this)->assertRedirect('/')->assertSessionHasNoErrors();

        authResumeSession($this, $first)->get('/portal/billing')->assertRedirect('/');
        authResumeSession($this, $second)->get('/portal/billing')->assertRedirect('/');
    });

    it('lets the contact log in again afterwards', function () {
        authLogInNewSession($this);
        authResetPasswordAsGuest($this);

        authLogInNewSession($this);

        $this->get('/portal/billing')->assertOk();
    });

    it('leaves the sessions alone when Sonar does not save the password', function () {
        sonar()->failWith('PATCH', authContactPath(), 500, 'Sonar is down.');
        $other = authLogInNewSession($this);

        authResetPasswordAsGuest($this)->assertSessionHasErrors();

        authResumeSession($this, $other)->get('/portal/billing')->assertOk();
    });

    it('logs out a session that logged in before versions were kept', function () {
        $earlier = customerSession();
        authResumeSession($this, $earlier)->get('/portal/billing')->assertOk();

        authResetPasswordAsGuest($this)->assertSessionHasNoErrors();

        authResumeSession($this, $earlier)->get('/portal/billing')->assertRedirect('/');
    });
});

describe('logging in while the password is being changed', function () {
    it('refuses the login when the password it checked has just been replaced', function () {
        authWhenLoginReadsTheVersion(function () {
            sonar()->failWith('POST', '/customer_portal/auth', 422, 'Invalid username or password.');
            ContactCredentialVersion::bump(SonarApi::CONTACT_ID);
        });

        $this->post('/', ['username' => SonarApi::USERNAME, 'password' => SonarApi::PASSWORD])
            ->assertSessionHasErrors()
            ->assertSessionMissing('authenticated');

        $this->get('/portal/billing')->assertRedirect('/');
    });

    it('keeps the login when the password it checked is still the current one', function () {
        authWhenLoginReadsTheVersion(fn () => ContactCredentialVersion::bump(SonarApi::CONTACT_ID));

        $this->post('/', ['username' => SonarApi::USERNAME, 'password' => SonarApi::PASSWORD])
            ->assertRedirect(authBillingUrl());

        expect(ContactCredentialVersion::current(SonarApi::CONTACT_ID))->toBe(1);
        $this->get('/portal/billing')->assertOk();
    });

    it('checks the password with Sonar once when nothing changes', function () {
        $this->post('/', ['username' => SonarApi::USERNAME, 'password' => SonarApi::PASSWORD])
            ->assertRedirect(authBillingUrl());

        expect(sonar()->requestsTo('POST', '/customer_portal/auth'))->toHaveCount(1);
    });
});
