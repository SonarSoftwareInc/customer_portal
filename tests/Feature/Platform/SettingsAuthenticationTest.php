<?php

/*
 * /settings is not behind the customer login. The only thing protecting it is
 * the settings key, so these tests pin down exactly when the key is accepted.
 */

it('shows the key form, and no settings, to a visitor who has not entered the key', function () {
    systemSetting(['mail_password' => 'smtp-secret', 'stripe_private_api_key' => 'sk_live_secret']);

    $this->get('/settings')
        ->assertOk()
        ->assertSee('name="key"', false)
        ->assertSee(trans('settings.settingsAuth'))
        ->assertDontSee('App Configuration')
        ->assertDontSee('smtp-secret')
        ->assertDontSee('sk_live_secret')
        ->assertDontSee('test-settings-key');

    expect(sonar()->requests())->toBe([]);
});

it('does not treat a customer login as access to the settings', function () {
    systemSetting(['mail_password' => 'smtp-secret']);

    $this->withSession(customerSession())
        ->get('/settings')
        ->assertOk()
        ->assertSee('name="key"', false)
        ->assertDontSee('smtp-secret');
});

it('only accepts the exact session flag the key form sets', function (mixed $flag) {
    systemSetting(['mail_password' => 'smtp-secret']);

    $this->withSession(['settings_authenticated' => $flag])
        ->get('/settings')
        ->assertOk()
        ->assertSee('name="key"', false)
        ->assertDontSee('smtp-secret');
})->with([
    'true' => [true],
    'the integer 1 older versions of the portal set' => [1],
    'the string 1' => ['1'],
    'zero' => [0],
    'two' => [2],
    'the key itself' => ['test-settings-key'],
    'the fingerprint of another key' => [hash('sha256', 'another-key')],
    'the fingerprint in upper case' => [strtoupper(hash('sha256', 'test-settings-key'))],
    'the fingerprint inside an array' => [[hash('sha256', 'test-settings-key')]],
]);

it('keeps a fingerprint of the key in the session, not the key', function () {
    systemSetting();

    $this->post('/settings/auth', ['key' => 'test-settings-key'])
        ->assertSessionHas('settings_authenticated', hash('sha256', 'test-settings-key'));

    expect(json_encode(session()->all()))->not->toContain('test-settings-key');
});

it('opens nothing for a session when the settings key is empty or missing', function (Closure $arrange) {
    systemSetting();
    $session = settingsSession();
    $arrange();

    $this->withSession($session)->get('/settings')->assertOk()->assertSee('name="key"', false);
    $this->withSession(['settings_authenticated' => hash('sha256', '')])
        ->get('/settings')->assertOk()->assertSee('name="key"', false);
    $this->withSession(['settings_authenticated' => hash('sha256', '')])
        ->getJson('/settings/subdivisions/US')->assertStatus(422);
})->with([
    'an empty key' => [fn () => App\SystemSetting::query()->update(['settings_key' => ''])],
    'no settings row' => [fn () => App\SystemSetting::query()->delete()],
]);

it('opens the settings for the correct key', function () {
    systemSetting();

    $this->from('/settings')
        ->post('/settings/auth', ['key' => 'test-settings-key'])
        ->assertRedirect('/settings')
        ->assertSessionHasNoErrors()
        ->assertSessionHas(settingsSession());
});

it('gives the visitor a new session ID once the key is accepted', function () {
    systemSetting();

    $this->get('/settings');
    $before = session()->getId();

    // The browser sends back the session cookie it was given before entering the key.
    $this->withCookie(session()->getName(), $before);
    $this->post('/settings/auth', ['key' => 'test-settings-key'])->assertSessionHas(settingsSession());

    expect(session()->getId())->not->toBe($before);
});

it('ignores whitespace around a pasted key', function () {
    systemSetting();

    $this->post('/settings/auth', ['key' => "  test-settings-key\n"])
        ->assertRedirect('/settings')
        ->assertSessionHas(settingsSession());
});

it('rejects a wrong key', function (string $key) {
    systemSetting();

    $this->from('/settings')
        ->post('/settings/auth', ['key' => $key])
        ->assertRedirect('/settings')
        ->assertSessionHasErrors()
        ->assertSessionMissing('settings_authenticated');

    expect(session('errors')->all())->toBe([trans('errors.invalidSettingsKey')]);
})->with([
    'a different key' => ['not-the-key'],
    'a prefix of the key' => ['test-settings'],
    'the key with a suffix' => ['test-settings-keyX'],
    'the key in another case' => ['TEST-SETTINGS-KEY'],
]);

it('requires a key that is a string', function (array $payload) {
    systemSetting();

    $this->from('/settings')
        ->post('/settings/auth', $payload)
        ->assertRedirect('/settings')
        ->assertSessionHasErrors('key')
        ->assertSessionMissing('settings_authenticated');
})->with([
    'nothing' => [[]],
    'an empty key' => [['key' => '']],
    'only whitespace' => [['key' => '   ']],
    'an array' => [['key' => ['test-settings-key']]],
]);

it('tells the visitor to generate a key when the portal has no settings yet', function () {
    $this->from('/settings')
        ->post('/settings/auth', ['key' => 'anything'])
        ->assertRedirect('/settings')
        ->assertSessionMissing('settings_authenticated');

    expect(session('errors')->all())->toBe([trans('errors.noKeyFound')]);
});

it('never accepts a key while the stored key is empty', function () {
    // settings_key is NOT NULL, so an empty string is the closest a row gets to "no key".
    systemSetting(['settings_key' => '']);

    $this->from('/settings')
        ->post('/settings/auth', ['key' => 'anything'])
        ->assertRedirect('/settings')
        ->assertSessionHasErrors()
        ->assertSessionMissing('settings_authenticated');
});

it('shows the rejection on the key form', function () {
    systemSetting();

    $this->followingRedirects()
        ->from('/settings')
        ->post('/settings/auth', ['key' => 'not-the-key'])
        ->assertOk()
        ->assertSee(trans('errors.invalidSettingsKey'))
        ->assertSee('name="key"', false);
});

describe('lockout', function () {
    beforeEach(function () {
        systemSetting();

        $this->platformFailedAttempts = function (int $times, array $server = []) {
            foreach (range(1, $times) as $attempt) {
                $this->withServerVariables($server)
                    ->from('/settings')
                    ->post('/settings/auth', ['key' => "wrong-$attempt"])
                    ->assertSessionMissing('settings_authenticated');
            }
        };
    });

    it('still accepts the key after ten wrong guesses', function () {
        ($this->platformFailedAttempts)(10);

        $this->post('/settings/auth', ['key' => 'test-settings-key'])
            ->assertRedirect('/settings')
            ->assertSessionHas(settingsSession());
    });

    it('refuses even the correct key after eleven wrong guesses', function () {
        ($this->platformFailedAttempts)(11);

        $this->from('/settings')
            ->post('/settings/auth', ['key' => 'test-settings-key'])
            ->assertRedirect('/settings')
            ->assertSessionMissing('settings_authenticated');

        expect(session('errors')->all())->toBe([trans('errors.tooManyFailedAuthenticationAttempts')]);
    });

    it('explains the lockout in the language the visitor chose', function () {
        ($this->platformFailedAttempts)(11);

        $this->withCookie('language', 'fr')
            ->from('/settings')
            ->post('/settings/auth', ['key' => 'test-settings-key']);

        expect(session('errors')->all())->toBe([trans('errors.tooManyFailedAuthenticationAttempts', [], 'fr')]);
    });

    it('lifts the lockout two minutes after the first wrong guess', function () {
        ($this->platformFailedAttempts)(11);

        $this->travel(119)->seconds();
        $this->post('/settings/auth', ['key' => 'test-settings-key'])
            ->assertSessionMissing('settings_authenticated');

        $this->travel(2)->seconds();
        $this->post('/settings/auth', ['key' => 'test-settings-key'])
            ->assertRedirect('/settings')
            ->assertSessionHas(settingsSession());
    });

    it('starts counting from zero again after a successful login', function () {
        ($this->platformFailedAttempts)(10);
        $this->post('/settings/auth', ['key' => 'test-settings-key'])->assertSessionHas(settingsSession());
        $this->flushSession();

        ($this->platformFailedAttempts)(10);

        $this->post('/settings/auth', ['key' => 'test-settings-key'])
            ->assertRedirect('/settings')
            ->assertSessionHas(settingsSession());
    });

    it('counts wrong guesses per client address', function () {
        ($this->platformFailedAttempts)(11, ['REMOTE_ADDR' => '198.51.100.7']);

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.8'])
            ->post('/settings/auth', ['key' => 'test-settings-key'])
            ->assertRedirect('/settings')
            ->assertSessionHas(settingsSession());
    });

    it('does not count requests that fail validation as wrong guesses', function () {
        foreach (range(1, 15) as $attempt) {
            $this->from('/settings')->post('/settings/auth', ['key' => ''])->assertSessionHasErrors('key');
        }

        $this->post('/settings/auth', ['key' => 'test-settings-key'])
            ->assertSessionHas(settingsSession());
    });

    it('lets a client reset its own count with X-Forwarded-For while proxies are not restricted', function () {
        // The default (TRUSTED_PROXIES_ENABLED off) trusts every address, so the
        // lockout is only as strong as the proxy in front of the portal.
        ($this->platformFailedAttempts)(11, ['REMOTE_ADDR' => '198.51.100.7']);

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->withHeader('X-Forwarded-For', '203.0.113.50')
            ->post('/settings/auth', ['key' => 'test-settings-key'])
            ->assertSessionHas(settingsSession());
    });

    it('keeps a client locked out whatever X-Forwarded-For says once proxies are restricted', function () {
        config(['trustedproxy.enabled' => true, 'trustedproxy.proxies' => '']);
        ($this->platformFailedAttempts)(11, ['REMOTE_ADDR' => '198.51.100.7']);

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->withHeader('X-Forwarded-For', '203.0.113.50')
            ->from('/settings')
            ->post('/settings/auth', ['key' => 'test-settings-key'])
            ->assertSessionMissing('settings_authenticated');

        expect(session('errors')->all())->toBe([trans('errors.tooManyFailedAuthenticationAttempts')]);
    });
});
