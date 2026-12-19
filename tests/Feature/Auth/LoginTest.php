<?php

use App\UsernameLanguage;
use Tests\Support\SonarApi;

require_once __DIR__.'/Helpers.php';

/**
 * Post the login form, as the login page does.
 */
function authAttemptLogin($test, array $overrides = [], string $ip = '127.0.0.1')
{
    return $test->from('/')
        ->withServerVariables(['REMOTE_ADDR' => $ip])
        ->post('/', array_merge([
            'username' => SonarApi::USERNAME,
            'password' => SonarApi::PASSWORD,
            'language' => 'en',
        ], $overrides));
}

function authFailLogin($test, int $times, array $overrides = [], string $ip = '127.0.0.1'): void
{
    for ($attempt = 0; $attempt < $times; $attempt++) {
        authAttemptLogin($test, array_merge(['password' => 'not-the-password'], $overrides), $ip);
    }
}

function authLoginRequestCount(): int
{
    return count(sonar()->requestsTo('POST', '/customer_portal/auth'));
}

describe('logging in', function () {
    it('sends the credentials to Sonar and keeps the returned user in the session', function () {
        authAttemptLogin($this)
            ->assertRedirect(authBillingUrl())
            ->assertSessionHas('authenticated', true)
            ->assertSessionHasNoErrors();

        $requests = sonar()->requestsTo('POST', '/customer_portal/auth');

        expect($requests)->toHaveCount(1)
            ->and($requests[0]['body'])->toBe(['username' => SonarApi::USERNAME, 'password' => SonarApi::PASSWORD])
            ->and(session('user')->account_id)->toBe(SonarApi::ACCOUNT_ID)
            ->and(session('user')->contact_id)->toBe(SonarApi::CONTACT_ID)
            ->and(session('user')->username)->toBe(SonarApi::USERNAME);
    });

    it('lets the logged in customer open the portal', function () {
        authAttemptLogin($this);

        $this->get('/portal/billing')->assertOk();
    });

    it('rejects credentials Sonar does not accept', function () {
        authAttemptLogin($this, ['password' => 'not-the-password'])
            ->assertRedirect('/')
            ->assertSessionMissing('authenticated')
            ->assertSessionMissing('user');

        expect(authFlashedErrors())->toBe(['Invalid username or password.']);
    });

    it('shows the failure on the login page', function () {
        authAttemptLogin($this, ['password' => 'not-the-password']);

        $this->get('/')->assertOk()->assertSee('Invalid username or password.');
    });

    it('treats a Sonar outage as a failed login', function () {
        sonar()->failWith('POST', '/customer_portal/auth', 500, 'Sonar is down.');

        authAttemptLogin($this)
            ->assertRedirect('/')
            ->assertSessionMissing('authenticated');

        expect(authFlashedErrors())->toBe(['Invalid username or password.']);
    });

    it('reports a failed login in the language of the visitor', function () {
        $this->withCookie('language', 'fr');

        authAttemptLogin($this, ['password' => 'not-the-password']);

        expect(authFlashedErrors())->toBe([trans('errors.loginFailed', [], 'fr')])
            ->and(trans('errors.loginFailed', [], 'fr'))->not->toBe(trans('errors.loginFailed', [], 'en'));
    });

    it('does not ask Sonar when the form is incomplete or invalid', function (array $input, string $field) {
        authAttemptLogin($this, $input)
            ->assertRedirect('/')
            ->assertSessionHasErrors($field)
            ->assertSessionMissing('authenticated');

        expect(authLoginRequestCount())->toBe(0);
    })->with([
        'no username' => [['username' => ''], 'username'],
        'username is not a string' => [['username' => ['a', 'b']], 'username'],
        'no password' => [['password' => ''], 'password'],
        'password is not a string' => [['password' => ['a', 'b']], 'password'],
        'unknown language' => [['language' => 'xx'], 'language'],
    ]);

    it('gives the visitor a new session ID once logged in', function () {
        $this->get('/');
        $before = session()->getId();

        // The browser sends back the session cookie it was given as a guest.
        $this->withCookie(session()->getName(), $before);
        authAttemptLogin($this)->assertSessionHas('authenticated', true);

        expect(session()->getId())->not->toBe($before);
    });

    it('logs in when the form has no language', function () {
        $this->from('/')
            ->post('/', ['username' => SonarApi::USERNAME, 'password' => SonarApi::PASSWORD])
            ->assertRedirect(authBillingUrl())
            ->assertSessionHas('authenticated', true);
    });
});

describe('remembering the language of a username', function () {
    it('stores the language chosen at login', function () {
        authAttemptLogin($this, ['language' => 'fr']);

        expect(UsernameLanguage::count())->toBe(1)
            ->and(UsernameLanguage::first()->only(['username', 'language']))
            ->toBe(['username' => SonarApi::USERNAME, 'language' => 'fr']);
    });

    it('replaces the stored language at the next login', function () {
        UsernameLanguage::create(['username' => SonarApi::USERNAME, 'language' => 'fr']);

        authAttemptLogin($this, ['language' => 'es']);

        expect(UsernameLanguage::count())->toBe(1)
            ->and(UsernameLanguage::first()->language)->toBe('es');
    });

    it('stores nothing when the login fails', function () {
        authAttemptLogin($this, ['password' => 'not-the-password', 'language' => 'fr']);

        expect(UsernameLanguage::count())->toBe(0);
    });
});

describe('login throttling', function () {
    it('still asks Sonar on the eleventh attempt after ten failures', function () {
        authFailLogin($this, 10);

        authAttemptLogin($this)->assertRedirect(authBillingUrl())->assertSessionHas('authenticated', true);

        expect(authLoginRequestCount())->toBe(11);
    });

    it('locks a username out after eleven failures, even with the right password', function () {
        authFailLogin($this, 11);

        authAttemptLogin($this)
            ->assertRedirect('/')
            ->assertSessionMissing('authenticated');

        expect(authFlashedErrors())->toBe([trans('errors.tooManyFailedAuthenticationAttempts')])
            ->and(authLoginRequestCount())->toBe(11);
    });

    it('lifts the lockout two minutes after the first failure', function () {
        authFailLogin($this, 11);

        $this->travel(119)->seconds();
        authAttemptLogin($this)->assertSessionMissing('authenticated');

        $this->travel(2)->seconds();
        authAttemptLogin($this)->assertRedirect(authBillingUrl())->assertSessionHas('authenticated', true);
    });

    it('does not extend the two minutes with later failures', function () {
        authFailLogin($this, 6);

        $this->travel(90)->seconds();
        authFailLogin($this, 5);
        authAttemptLogin($this)->assertSessionMissing('authenticated');

        $this->travel(31)->seconds();
        authAttemptLogin($this)->assertRedirect(authBillingUrl())->assertSessionHas('authenticated', true);
    });

    it('forgets earlier failures after a successful login', function () {
        authFailLogin($this, 10);
        authAttemptLogin($this)->assertSessionHas('authenticated', true);
        $this->flushSession();

        authFailLogin($this, 10);
        authAttemptLogin($this)->assertRedirect(authBillingUrl())->assertSessionHas('authenticated', true);
    });

    it('counts failures per username', function () {
        authFailLogin($this, 11, ['username' => 'somebody.else']);

        authAttemptLogin($this)->assertRedirect(authBillingUrl())->assertSessionHas('authenticated', true);
    });

    it('counts failures per client address', function () {
        authFailLogin($this, 11, [], '203.0.113.7');

        authAttemptLogin($this, [], '203.0.113.7')->assertSessionMissing('authenticated');
        authAttemptLogin($this, [], '203.0.113.8')->assertRedirect(authBillingUrl());
    });
});

describe('logging out', function () {
    it('ends the session and returns to the login page', function () {
        $this->withSession(customerSession())
            ->post('/logout')
            ->assertRedirect('/')
            ->assertSessionMissing('authenticated')
            ->assertSessionMissing('user');

        $this->get('/portal/billing')->assertRedirect('/');
    });

    it('sends a guest to the login page', function () {
        $this->post('/logout')->assertRedirect('/');
    });

    it('does not end the session on a GET request', function () {
        $this->withSession(customerSession())
            ->get('/logout')
            ->assertStatus(405)
            ->assertSessionHas('authenticated', true);
    });

    it('is offered in the sidebar only as forms that post the session token', function () {
        config(['customer_portal.ticketing_enabled' => true]);

        $html = $this->withSession(customerSession())->get('/portal/tickets/create')->assertOk()->getContent();

        $document = new DOMDocument();
        @$document->loadHTML($html);
        $xpath = new DOMXPath($document);

        $forms = $xpath->query('//form[@action="/logout"]');
        expect($forms)->toHaveCount(3)
            ->and($xpath->query('//a[contains(@href, "logout")]'))->toHaveCount(0);

        foreach ($forms as $form) {
            expect(strtoupper($form->getAttribute('method')))->toBe('POST')
                ->and($xpath->query('.//input[@name="_token"]', $form)->item(0)?->getAttribute('value'))->toBe(session()->token())
                ->and($xpath->query('.//button[@type="submit"]', $form))->toHaveCount(1);
        }
    });
});
