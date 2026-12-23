<?php

use App\CreationToken;
use App\PasswordReset;
use Tests\Support\SonarApi;

require_once __DIR__.'/Helpers.php';

/*
 * A customer's session lasts as long as the login it was opened with. These
 * tests act as two browsers of one customer: withSession(customerSession())
 * is the browser that was logged in before the change.
 */

const AUTH_NEW_PASSWORD = 'vexing-Quartz-lantern-73-orbit';

function authChangePasswordOnProfile($test)
{
    return $test->patch('/portal/profile/password', [
        'current_password' => SonarApi::PASSWORD,
        'new_password' => AUTH_NEW_PASSWORD,
        'new_password_confirmation' => AUTH_NEW_PASSWORD,
    ]);
}

function authEmailedReset(array $attributes = []): PasswordReset
{
    return PasswordReset::create(array_merge([
        'token' => 'reset-token-0123456789abcdefghijk',
        'email' => 'ada@example.com',
        'account_id' => SonarApi::ACCOUNT_ID,
        'contact_id' => SonarApi::CONTACT_ID,
    ], $attributes));
}

/** The browser that was logged in before the change is a guest from now on. */
function authExpectLoggedOut($test): void
{
    $test->get('/portal/agreements/8500')->assertRedirect('/')->assertSessionMissing(['authenticated', 'user']);

    expect(authFlashedErrors())->toBe([trans('errors.notAuthenticated')])
        ->and(sonar()->requestsBeyondContact())->toBe([]);

    $test->get('/')->assertOk()->assertSee('name="password"', false);
}

beforeEach(function () {
    authPortalSettings(['password_strength_required' => 1, 'contracts_enabled' => true]);
});

describe('a change made through the portal', function () {
    it('logs out the other browsers when the password is changed on the profile page', function () {
        $this->withSession(customerSession());
        authChangePasswordOnProfile($this)->assertSessionHas('success');
        sonar()->reset();

        $this->withSession(customerSession());
        authExpectLoggedOut($this);
    });

    it('logs out the browser that changed the password as well, and tells the customer to log in again', function () {
        $this->withSession(customerSession())->get('/portal/profile')->assertOk();
        $before = session()->getId();
        $this->withCookie(session()->getName(), $before);

        authChangePasswordOnProfile($this)
            ->assertRedirect('/')
            ->assertSessionMissing(['authenticated', 'user']);

        expect(session()->getHandler()->read($before))->toBe('');
        $this->get('/')->assertOk()->assertSee(trans('register.passwordReset'));
    });

    it('confirms the change in the language the customer chose', function () {
        App\UsernameLanguage::create(['username' => SonarApi::USERNAME, 'language' => 'fr']);

        $this->withSession(customerSession());

        authChangePasswordOnProfile($this)->assertSessionHas('success', trans('register.passwordReset', [], 'fr'));
    });

    it('leaves every session alone when Sonar refuses the new password', function () {
        sonar()->failWith('PATCH', authContactPath(), 422, 'The password is not acceptable.');

        $this->withSession(customerSession());
        authChangePasswordOnProfile($this)->assertSessionMissing('success');

        $this->withSession(customerSession())->get('/portal/profile')->assertOk();
    });

    it('logs out every browser when the password is reset with an emailed link', function () {
        $this->post('/reset/'.authEmailedReset()->token, [
            'email' => 'ada@example.com',
            'password' => AUTH_NEW_PASSWORD,
            'password_confirmation' => AUTH_NEW_PASSWORD,
        ])->assertRedirect('/')->assertSessionHas('success');
        sonar()->reset();

        $this->withSession(customerSession());
        authExpectLoggedOut($this);
    });

    it('logs out every browser when the login is created anew, even with the same username', function () {
        authContactInSonar(['username' => null]);
        $token = CreationToken::create([
            'token' => 'creation-token-0123456789abcdefgh',
            'email' => 'ada@example.com',
            'account_id' => SonarApi::ACCOUNT_ID,
            'contact_id' => SonarApi::CONTACT_ID,
        ]);
        $this->post("/create/{$token->token}", [
            'email' => 'ada@example.com',
            'username' => SonarApi::USERNAME,
            'password' => AUTH_NEW_PASSWORD,
            'password_confirmation' => AUTH_NEW_PASSWORD,
        ])->assertRedirect('/')->assertSessionHas('success');
        sonar()->reset();

        $this->withSession(customerSession());
        authExpectLoggedOut($this);
    });

    it('does not log out the customer of another contact', function () {
        $this->withSession(customerSession());
        authChangePasswordOnProfile($this)->assertSessionHas('success');

        $this->withSession(otherCustomerSession(['contact_id' => 2002, 'username' => 'grace']))
            ->get('/portal/profile')
            ->assertOk();
    });

    it('lets the customer log in again after the change', function () {
        $this->withSession(customerSession());
        authChangePasswordOnProfile($this);

        $this->post('/', ['username' => SonarApi::USERNAME, 'password' => SonarApi::PASSWORD, 'language' => 'en'])
            ->assertSessionHas('authenticated', true);
        $this->get('/portal/profile')->assertOk();
    });

    it('withdraws the reset link that was emailed before the change', function () {
        $reset = authEmailedReset();
        $other = authEmailedReset(['token' => 'token-of-another-contact', 'contact_id' => 2002]);

        $this->withSession(customerSession());
        authChangePasswordOnProfile($this)->assertSessionHas('success');

        expect(PasswordReset::pluck('token')->all())->toBe([$other->token]);
    });
});

describe('a change made in Sonar', function () {
    it('logs the customer out', function (array $contact) {
        authContactInSonar($contact);

        $this->withSession(customerSession());
        authExpectLoggedOut($this);
    })->with([
        'the login is removed' => [['username' => null]],
        'the username is changed' => [['username' => 'someone.new']],
        'the email address is changed' => [['email_address' => 'someone.new@example.com']],
        'the email address is removed' => [['email_address' => null]],
    ]);

    it('shows a customer whose contact was deleted nothing but the login page', function () {
        sonar()->failWith('GET', authContactPath(), 404, 'Not found.');

        $this->withSession(customerSession())
            ->followingRedirects()
            ->get('/portal/agreements/8500')
            ->assertOk()
            ->assertSee('name="password"', false);

        expect(sonar()->requestsBeyondContact())->toBe([]);
    });
});

it('stays logged in after the customer changes their own email address', function () {
    // Sonar's answer, not what was typed, is what later requests are compared with.
    $saved = ['id' => SonarApi::CONTACT_ID, 'username' => SonarApi::USERNAME, 'email_address' => 'ada.new@example.com'];
    sonar()->respondWith('PATCH', authContactPath(), $saved);

    $this->withSession(customerSession())
        ->patch('/portal/profile', ['name' => 'Ada Example', 'email_address' => 'Ada.New@example.com'])
        ->assertSessionHas('success');
    authContactInSonar(['email_address' => 'ada.new@example.com']);

    $this->get('/portal/profile')->assertOk()->assertSee('ada.new@example.com');
});

it('does not accept a session that does not say which login it was opened with', function () {
    $session = customerSession();
    unset($session['credential_change_id']);

    $this->withSession($session);
    authExpectLoggedOut($this);
});

it('keeps the settings page unlocked when a guest opens a customer page', function () {
    $this->withSession(settingsSession())->get('/portal/billing')->assertRedirect('/');

    $this->get('/settings')->assertOk()->assertSee('name="isp_name"', false);
});
