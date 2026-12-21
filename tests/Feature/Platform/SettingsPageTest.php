<?php

/*
 * The settings page itself, and the list of states/provinces its country
 * selector fetches. Both must stay closed until the settings key was entered.
 */

dataset('platform settings sessions without the key', [
    'no session' => [[]],
    'a logged in customer' => [fn () => customerSession()],
    'a truthy flag' => [['settings_authenticated' => true]],
    'the flag older versions of the portal set' => [['settings_authenticated' => 1]],
    'the fingerprint of a key that is not the current one' => [['settings_authenticated' => hash('sha256', 'old-key')]],
    'the key itself' => [['settings_authenticated' => 'test-settings-key']],
]);

describe('settings page', function () {
    beforeEach(function () {
        sonar()->respondWith('GET', '/system/tickets/inbound_email_accounts', [
            ['id' => 11, 'name' => 'Support inbox'],
            ['id' => 12, 'name' => 'Billing inbox'],
        ]);
        sonar()->respondWith('GET', '/system/tickets/ticket_groups', [
            ['id' => 21, 'name' => 'Tier one'],
            ['id' => 22, 'name' => 'Field techs'],
        ]);
    });

    it('shows the stored settings once the key was entered', function () {
        systemSetting([
            'url' => 'https://portal.example.com',
            'isp_name' => 'Example Fiber',
            'mail_host' => 'smtp.example.com',
            'mail_from_address' => 'noreply@example.com',
            'customer_service_contact_phone' => '555-0100',
        ]);

        $this->withSession(settingsSession())
            ->get('/settings')
            ->assertOk()
            ->assertSee('App Configuration')
            ->assertSee('value="https://portal.example.com"', false)
            ->assertSee('value="Example Fiber"', false)
            ->assertSee('value="smtp.example.com"', false)
            ->assertSee('value="noreply@example.com"', false)
            ->assertSee('value="555-0100"', false);
    });

    it('never prints the settings key', function () {
        systemSetting(['settings_key' => 'a-very-secret-settings-key']);

        $this->withSession(settingsSession())
            ->get('/settings')
            ->assertOk()
            ->assertDontSee('a-very-secret-settings-key');
    });

    it('offers the inbound email accounts and ticket groups Sonar knows', function () {
        systemSetting(['inbound_email_account_id' => 12, 'ticket_group_id' => 21]);

        $this->withSession(settingsSession())
            ->get('/settings')
            ->assertOk()
            ->assertSee('<option value="11">Support inbox</option>', false)
            ->assertSee('<option value="12" selected="selected">Billing inbox</option>', false)
            ->assertSee('<option value="21" selected="selected">Tier one</option>', false)
            ->assertSee('<option value="22">Field techs</option>', false);

        expect(sonar()->requestsTo('GET', '/system/tickets/inbound_email_accounts'))->toHaveCount(1)
            // Ticket groups are paginated: the portal asks until a page comes back empty.
            ->and(sonar()->requestsTo('GET', '/system/tickets/ticket_groups'))->toHaveCount(2);
    });

    it('renders with the defaults before any settings were saved', function () {
        $this->withSession(settingsSession())
            ->get('/settings')
            ->assertOk()
            ->assertSee('App Configuration')
            ->assertSee('value="ISP"', false)
            ->assertSee('value="25"', false);
    });

    it('offers every translated language as the locale', function () {
        systemSetting(['locale' => 'fr']);

        $response = $this->withSession(settingsSession())->get('/settings')->assertOk();

        foreach (getAvailableLanguages() as $code => $name) {
            $selected = $code === 'fr' ? ' selected="selected"' : '';
            $response->assertSee('<option value="'.$code.'"'.$selected.'>'.htmlentities($name).'</option>', false);
        }
    });

    it('escapes stored values', function () {
        systemSetting(['isp_name' => '"><script>alert(1)</script>']);

        $this->withSession(settingsSession())
            ->get('/settings')
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false);
    });

    it('lets a ticked box be unticked after a save that failed', function () {
        $html = $this->withSession(settingsSession() + ['_old_input' => ['ticketing_enabled' => '1', 'paypal_enabled' => '0']])
            ->get('/settings')
            ->assertOk()
            ->getContent();

        // An unticked box sends the hidden field before it, so that field has to stay 0.
        expect($html)
            ->toContain('<input type="hidden" name="ticketing_enabled" value="0">')
            ->toContain('<input type="hidden" name="paypal_enabled" value="0">')
            ->toMatch('/<input[^>]*type="checkbox"[^>]*name="ticketing_enabled"[^>]* checked/')
            ->not->toMatch('/<input[^>]*type="checkbox"[^>]*name="paypal_enabled"[^>]* checked/');
    });

    it('styles the file inputs like the other fields', function () {
        $html = $this->withSession(settingsSession())->get('/settings')->assertOk()->getContent();

        foreach (['image', 'cover', 'fcclabels'] as $name) {
            expect($html)->toContain('<input class="form-control" type="file" name="'.$name.'">');
        }
    });

    it('says what to check when Sonar cannot list the ticket settings', function () {
        sonar()->failWith('GET', '/system/tickets/inbound_email_accounts', 500, 'Sonar is down');

        $this->withSession(settingsSession())
            ->get('/settings')
            ->assertOk()
            ->assertSee(trans('errors.settingsSonarRequestFailed'));
    });

    it('does not ask Sonar for anything before the key was entered', function (array $session) {
        systemSetting();

        $this->withSession($session)->get('/settings')->assertOk()->assertDontSee('App Configuration');

        expect(sonar()->requests())->toBe([]);
    })->with('platform settings sessions without the key');
});

describe('GET /settings/subdivisions/{country}', function () {
    it('refuses to answer before the key was entered', function (array $session) {
        systemSetting();

        $this->withSession($session)
            ->getJson('/settings/subdivisions/US')
            ->assertStatus(422)
            ->assertExactJson(['error' => trans('errors.invalidSettingsKey')]);
    })->with('platform settings sessions without the key');

    it('lists the states of a country by code and name', function () {
        $this->withSession(settingsSession())
            ->getJson('/settings/subdivisions/US')
            ->assertOk()
            ->assertJsonPath('subdivisions.WI', 'Wisconsin')
            ->assertJsonPath('subdivisions.CA', 'California');
    });

    it('lists the subdivisions of other countries by name only', function () {
        $subdivisions = $this->withSession(settingsSession())
            ->getJson('/settings/subdivisions/DE')
            ->assertOk()
            ->json('subdivisions');

        expect($subdivisions)->not->toBeEmpty()
            ->and(array_keys($subdivisions))->toBe(array_values($subdivisions))
            ->and($subdivisions)->toHaveKey('Bayern');
    });

    it('rejects a country code it does not know', function (string $country) {
        $this->withSession(settingsSession())
            ->getJson('/settings/subdivisions/'.$country)
            ->assertStatus(422)
            ->assertExactJson(['error' => $country.' is not a valid country code.']);
    })->with(['XX', 'us', 'United States']);
});
