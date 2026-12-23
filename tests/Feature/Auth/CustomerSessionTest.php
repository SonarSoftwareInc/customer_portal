<?php

use App\CreationToken;
use App\CredentialChange;
use App\PasswordReset;
use Illuminate\Support\Facades\Exceptions;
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
        ->patch('/portal/profile', ['name' => 'Ada Example', 'email_address' => 'Ada.New@example.com', 'current_password' => SonarApi::PASSWORD])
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

it('lets a customer whose session has ended log in from the first page they open', function (string $page) {
    authContactInSonar(['username' => 'someone.new']);

    $html = $this->withSession(customerSession())->get($page)->assertOk()->getContent();

    expect(session()->token())->toBeString()->not->toBeEmpty()
        ->and($html)->toContain('name="_token" value="'.session()->token().'"');
})->with(['/', '/reset', '/register']);

describe('a change that Sonar received but whose answer was lost', function () {
    it('logs out every browser when it was made on the profile page', function (int $status) {
        sonar()->loseAnswersFrom('PATCH', authContactPath(), $status);
        $reset = authEmailedReset();

        $this->withSession(customerSession());
        authChangePasswordOnProfile($this)
            ->assertRedirect('/')
            ->assertSessionMissing(['authenticated', 'user', 'success']);
        expect(authFlashedErrors())->toBe([trans('errors.unexpectedError')])
            ->and(PasswordReset::find($reset->id))->toBeNull();
        sonar()->reset();

        $this->withSession(customerSession());
        authExpectLoggedOut($this);
    })->with([504, 200]);

    it('logs out every browser when it was made with an emailed reset link', function (int $status) {
        sonar()->loseAnswersFrom('PATCH', authContactPath(), $status);
        $this->post('/reset/'.authEmailedReset()->token, [
            'email' => 'ada@example.com',
            'password' => AUTH_NEW_PASSWORD,
            'password_confirmation' => AUTH_NEW_PASSWORD,
        ])->assertRedirect('/')->assertSessionMissing('success');
        expect(authFlashedErrors())->toBe([trans('errors.unexpectedError')]);
        sonar()->reset();

        $this->withSession(customerSession());
        authExpectLoggedOut($this);
    })->with([504, 200]);

    it('logs out every browser when it created the login', function (int $status) {
        sonar()->loseAnswersFrom('PATCH', authContactPath(), $status);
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
        ])->assertSessionMissing('success');
        sonar()->reset();

        $this->withSession(customerSession());
        authExpectLoggedOut($this);
    })->with([504, 200]);
});

describe('a change that cannot be recorded', function () {
    beforeEach(function () {
        Exceptions::fake();
        CredentialChange::creating(fn () => throw new RuntimeException('The database is unavailable.'));
    });

    it('still confirms a new password and logs out every browser once the database is back', function () {
        $this->withSession(customerSession());
        authChangePasswordOnProfile($this)
            ->assertRedirect('/')
            ->assertSessionHas('success')
            ->assertSessionMissing(['authenticated', 'user']);
        Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'The database is unavailable.');

        CredentialChange::flushEventListeners();
        sonar()->reset();

        $this->withSession(customerSession());
        authExpectLoggedOut($this);
        expect(CredentialChange::count())->toBe(1);
    });

    it('withdraws the emailed reset link once the database is back', function () {
        $reset = authEmailedReset();
        $form = ['email' => 'ada@example.com', 'password' => AUTH_NEW_PASSWORD, 'password_confirmation' => AUTH_NEW_PASSWORD];

        $this->post("/reset/{$reset->token}", $form)->assertRedirect('/')->assertSessionHas('success');
        CredentialChange::flushEventListeners();
        sonar()->reset();

        $this->post("/reset/{$reset->token}", $form)->assertRedirect('/reset');
        expect(PasswordReset::count())->toBe(0)
            ->and(sonar()->requestsTo('PATCH', authContactPath()))->toBe([]);
    });

    it('still creates the login', function () {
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
    });
});

describe('requests that overlap a change of the email address', function () {
    beforeEach(function () {
        // One browser: every request has the same session ID.
        $this->withSession(customerSession())->get('/portal/profile')->assertOk();
        $this->withCookie(session()->getName(), session()->getId());
    });

    it('keeps the browser that made the change logged in when a slower request restores its old session', function () {
        $saved = ['id' => SonarApi::CONTACT_ID, 'username' => SonarApi::USERNAME, 'email_address' => 'ada.new@example.com'];
        sonar()->respondWith('PATCH', authContactPath(), $saved);
        $this->patch('/portal/profile', ['name' => 'Ada Example', 'email_address' => 'Ada.New@example.com', 'current_password' => SonarApi::PASSWORD])
            ->assertSessionHas('success');
        authContactInSonar(['email_address' => 'ada.new@example.com']);

        // The slower request saves the whole session as it was when that request started.
        session()->put(customerSession());
        session()->save();

        $this->get('/portal/profile')->assertOk();
        expect(session('user')->email_address)->toBe('ada.new@example.com');
    });

    it('accepts the new address from the moment Sonar may have it, before the change has finished', function () {
        (new App\Services\CustomerSession(session()->driver()))->expectEmailAddress('Ada.New@example.com');
        authContactInSonar(['email_address' => 'ada.new@example.com']);

        $this->get('/portal/profile')->assertOk();
    });

    it('still logs that browser out when Sonar staff change the address again', function () {
        $this->patch('/portal/profile', ['name' => 'Ada Example', 'email_address' => 'ada.new@example.com', 'current_password' => SonarApi::PASSWORD]);
        authContactInSonar(['email_address' => 'someone.else@example.com']);

        $this->get('/portal/profile')->assertRedirect('/');
    });

    it('does not expect an address that Sonar refused', function () {
        sonar()->failWith('PATCH', authContactPath(), 422, 'That address is not acceptable.');
        $this->patch('/portal/profile', ['name' => 'Ada Example', 'email_address' => 'ada.new@example.com', 'current_password' => SonarApi::PASSWORD])
            ->assertSessionMissing('success');
        authContactInSonar(['email_address' => 'ada.new@example.com']);

        $this->get('/portal/profile')->assertRedirect('/');
    });
});

it('logs out another browser when the customer changes their email address', function () {
    $this->withSession(customerSession())->get('/portal/profile')->assertOk();
    $this->withCookie(session()->getName(), session()->getId());
    $this->patch('/portal/profile', ['name' => 'Ada Example', 'email_address' => 'ada.new@example.com', 'current_password' => SonarApi::PASSWORD])
        ->assertSessionHas('success');
    authContactInSonar(['email_address' => 'ada.new@example.com']);

    session()->setId(Illuminate\Support\Str::random(40));
    $this->withCookie(session()->getName(), session()->getId());
    $this->withSession(customerSession())->get('/portal/profile')->assertRedirect('/');
});

describe('a request made by a script', function () {
    it('is refused with an error status once the login has changed', function () {
        authContactInSonar(['username' => null]);

        $this->withSession(customerSession())
            ->get('/portal/billing/subdivisions/US', ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => '*/*'])
            ->assertStatus(401)
            ->assertExactJson(['error' => trans('errors.notAuthenticated')])
            ->assertSessionMissing(['authenticated', 'user']);
    });
});
