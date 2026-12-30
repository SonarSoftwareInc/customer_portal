<?php

use App\SystemSetting;
use Tests\Support\SonarApi;

/*
 * The "My details" page: showing and changing the contact's name, email
 * address and phone numbers, and the cache ContactService keeps of the contact.
 */

const ACCOUNT_CONTACT_PATH = '/accounts/'.SonarApi::ACCOUNT_ID.'/contacts/'.SonarApi::CONTACT_ID;

/** A valid submission of the profile form. */
function accountProfileForm(array $overrides = []): array
{
    return array_merge([
        'name' => 'Ada Lovelace',
        'email_address' => 'ada.lovelace@example.com',
        'home_phone' => '(555) 555-0111',
        'mobile_phone' => '555-555-0100',
        'work_phone' => null,
        'fax' => null,
        'current_password' => SonarApi::PASSWORD,
    ], $overrides);
}

beforeEach(function () {
    systemSetting();
    sonar()->respondWith('PATCH', ACCOUNT_CONTACT_PATH, ['id' => SonarApi::CONTACT_ID]);
});

describe('showing the profile', function () {
    it('shows the contact details Sonar holds', function () {
        $this->withSession(customerSession())
            ->get('/portal/profile')
            ->assertOk()
            ->assertSee('value="Ada Example"', false)
            ->assertSee('value="ada@example.com"', false)
            ->assertSee('value="5555550100"', false);
    });

    it('puts each phone number in its own field', function () {
        sonar()->respondWith('GET', ACCOUNT_CONTACT_PATH, [
            'id' => SonarApi::CONTACT_ID,
            'name' => 'Ada Example',
            'role' => 'Account holder',
            'email_address' => 'ada@example.com',
            'username' => SonarApi::USERNAME,
            'phone_numbers' => [
                'home' => ['number' => '5555550111', 'extension' => null],
                'work' => ['number' => '5555550122', 'extension' => '9'],
                'fax' => ['number' => '5555550133', 'extension' => null],
            ],
        ]);

        $html = $this->withSession(customerSession())->get('/portal/profile')->assertOk()->getContent();

        expect($html)
            ->toMatch('/<input[^>]*name="home_phone"[^>]*value="5555550111"/')
            ->toMatch('/<input[^>]*name="work_phone"[^>]*value="5555550122"/')
            ->toMatch('/<input[^>]*name="fax"[^>]*value="5555550133"/')
            ->toMatch('/<input[^>]*name="mobile_phone"[^>]* value[ >]/');
    });

    it('shows a contact that has no phone numbers', function () {
        sonar()->respondWith('GET', ACCOUNT_CONTACT_PATH, [
            'id' => SonarApi::CONTACT_ID,
            'name' => 'Ada Example',
            'role' => null,
            'email_address' => null,
            'username' => SonarApi::USERNAME,
            'phone_numbers' => [],
        ]);

        $html = $this->withSession(customerSession(['email_address' => null]))->get('/portal/profile')->assertOk()->getContent();

        expect(preg_match_all('/<input[^>]*name="(home_phone|mobile_phone|work_phone|fax)"[^>]* value[ >]/', $html))->toBe(4);
    });

    it('escapes HTML in the contact name', function () {
        sonar()->respondWith('GET', ACCOUNT_CONTACT_PATH, [
            'id' => SonarApi::CONTACT_ID,
            'name' => '"><script>alert(1)</script>',
            'role' => null,
            'email_address' => 'ada@example.com',
            'username' => SonarApi::USERNAME,
            'phone_numbers' => [],
        ]);

        $this->withSession(customerSession())
            ->get('/portal/profile')
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false);
    });

    it('uses the default country on a portal whose settings were never saved', function () {
        SystemSetting::query()->delete();

        $this->withSession(customerSession())
            ->get('/portal/profile')
            ->assertOk()
            ->assertSee('data-mask', false);
    });

    it('masks phone numbers as North American ones only for a US portal', function (string $country, bool $masked) {
        systemSetting(['country' => $country]);

        $response = $this->withSession(customerSession())->get('/portal/profile')->assertOk();

        $masked
            ? $response->assertSee('data-mask="(000) 000-0000"', false)
            : $response->assertDontSee('data-mask="(000) 000-0000"', false);
    })->with([
        'United States' => ['US', true],
        'Canada' => ['CA', false],
    ]);

    it('offers the profile, password and language forms', function () {
        $this->withSession(customerSession())
            ->get('/portal/profile')
            ->assertOk()
            ->assertSee('id="profileForm"', false)
            ->assertSee('id="email_current_password"', false)
            ->assertSee('id="passwordForm"', false)
            ->assertSee('name="current_password"', false)
            ->assertSee('name="new_password_confirmation"', false);
    });
});

/** How often the profile itself was fetched, beyond the lookup that checks the session on each of the given requests. */
function accountProfileFetches(int $requests): int
{
    return count(sonar()->requestsTo('GET', ACCOUNT_CONTACT_PATH)) - $requests;
}

describe('the contact cache', function () {
    it('asks Sonar for the contact once and then serves it from the cache', function () {
        $this->withSession(customerSession())->get('/portal/profile')->assertOk();
        $this->withSession(customerSession())->get('/portal/profile')->assertOk();

        expect(accountProfileFetches(2))->toBe(1);
    });

    it('asks Sonar again once the cached contact is ten minutes old', function () {
        $this->withSession(customerSession())->get('/portal/profile')->assertOk();

        $this->travel(9)->minutes();
        $this->withSession(customerSession())->get('/portal/profile')->assertOk();
        expect(accountProfileFetches(2))->toBe(1);

        $this->travel(2)->minutes();
        $this->withSession(customerSession())->get('/portal/profile')->assertOk();
        expect(accountProfileFetches(3))->toBe(2);
    });

    it('keeps a separate cache entry for each contact', function () {
        $otherContact = '/accounts/'.SonarApi::ACCOUNT_ID.'/contacts/2002';
        sonar()->respondWith('GET', $otherContact, [
            'id' => 2002,
            'name' => 'Grace Example',
            'role' => null,
            'email_address' => 'grace@example.com',
            'username' => 'grace.example',
            'phone_numbers' => [],
        ]);

        $this->withSession(customerSession())->get('/portal/profile')->assertSee('value="Ada Example"', false);

        $this->withSession(customerSession(['contact_id' => 2002, 'username' => 'grace.example', 'email_address' => 'grace@example.com']))
            ->get('/portal/profile')
            ->assertOk()
            ->assertSee('value="Grace Example"', false)
            ->assertDontSee('value="Ada Example"', false);
    });

    it('forgets the cached contact after a successful update', function () {
        $this->withSession(customerSession())->get('/portal/profile')->assertOk();
        $this->withSession(customerSession())->patch('/portal/profile', accountProfileForm())->assertRedirect();
        $this->withSession(customerSession())->get('/portal/profile')->assertOk();

        expect(accountProfileFetches(3))->toBe(2);
    });

    it('keeps the cached contact when the update is rejected by Sonar', function () {
        sonar()->failWith('PATCH', ACCOUNT_CONTACT_PATH, 422, 'Nope.');

        $this->withSession(customerSession())->get('/portal/profile')->assertOk();
        $this->withSession(customerSession())->patch('/portal/profile', accountProfileForm())->assertRedirect();
        $this->withSession(customerSession())->get('/portal/profile')->assertOk();

        expect(accountProfileFetches(3))->toBe(1);
    });
});

describe('updating the profile', function () {
    it('sends the new details to Sonar and confirms', function () {
        $this->withSession(customerSession())
            ->patch('/portal/profile', accountProfileForm())
            ->assertRedirect('/portal/profile')
            ->assertSessionHas('success', 'Profile updated.')
            ->assertSessionHasNoErrors();

        $updates = sonar()->requestsTo('PATCH', ACCOUNT_CONTACT_PATH);

        expect($updates)->toHaveCount(1)
            ->and($updates[0]['body'])->toBe([
                'name' => 'Ada Lovelace',
                'email_address' => 'ada.lovelace@example.com',
                'phone_numbers' => [
                    'home' => ['number' => '5555550111', 'extension' => null],
                    'mobile' => ['number' => '5555550100', 'extension' => null],
                ],
            ]);
    });

    it('strips everything but digits from phone numbers', function () {
        $this->withSession(customerSession())
            ->patch('/portal/profile', accountProfileForm([
                'home_phone' => '+1 (555) 555-0111 ext. 2',
                'mobile_phone' => null,
                'work_phone' => '555.555.0122',
                'fax' => '555 555 0133',
            ]))
            ->assertRedirect('/portal/profile');

        expect(sonar()->requestsTo('PATCH', ACCOUNT_CONTACT_PATH)[0]['body']['phone_numbers'])->toBe([
            'home' => ['number' => '155555501112', 'extension' => null],
            'work' => ['number' => '5555550122', 'extension' => null],
            'fax' => ['number' => '5555550133', 'extension' => null],
        ]);
    });

    it('removes a phone number the customer cleared', function () {
        $this->withSession(customerSession())
            ->patch('/portal/profile', accountProfileForm(['home_phone' => null, 'mobile_phone' => null]))
            ->assertRedirect('/portal/profile');

        expect(sonar()->requestsTo('PATCH', ACCOUNT_CONTACT_PATH)[0]['body']['phone_numbers'])->toBeEmpty();
    });

    it('updates the contact of the logged in customer, whatever the form says', function () {
        $this->withSession(customerSession())
            ->patch('/portal/profile', accountProfileForm(['contact_id' => 9999, 'account_id' => 8888]))
            ->assertRedirect('/portal/profile');

        $patches = array_filter(sonar()->requests(), fn (array $request) => $request['method'] === 'PATCH');

        expect(array_column($patches, 'path'))->toBe([ACCOUNT_CONTACT_PATH]);
    });

    it('rejects an invalid form without calling Sonar', function (array $input, string $field) {
        $this->withSession(customerSession())
            ->from('/portal/profile')
            ->patch('/portal/profile', accountProfileForm($input))
            ->assertRedirect('/portal/profile')
            ->assertSessionHasErrors($field)
            ->assertSessionMissing('success');

        expect(sonar()->requestsTo('PATCH', ACCOUNT_CONTACT_PATH))->toBeEmpty();
    })->with([
        'no name' => [['name' => null], 'name'],
        'a blank name' => [['name' => '   '], 'name'],
        'a name that is not text' => [['name' => ['Ada']], 'name'],
        'no email address' => [['email_address' => null], 'email_address'],
        'a malformed email address' => [['email_address' => 'not-an-email'], 'email_address'],
        'an email address without a domain' => [['email_address' => 'ada@'], 'email_address'],
    ]);

    it('rejects an email address Sonar would not accept instead of crashing', function () {
        // Laravel's "email" rule follows the RFC and accepts this; the framework
        // package's Contact::setEmailAddress() does not and throws.
        $this->withSession(customerSession())
            ->from('/portal/profile')
            ->patch('/portal/profile', accountProfileForm(['email_address' => 'ada@localhost']))
            ->assertRedirect('/portal/profile')
            ->assertSessionHasErrors();
    });

    it('tells the customer when Sonar rejects the update', function () {
        sonar()->failWith('PATCH', ACCOUNT_CONTACT_PATH, 422, 'The email address has already been taken.');

        $this->withSession(customerSession())
            ->from('/portal/profile')
            ->patch('/portal/profile', accountProfileForm())
            ->assertRedirect('/portal/profile')
            ->assertSessionHasInput('name', 'Ada Lovelace')
            ->assertSessionMissing('success');

        expect(session('errors')->all())->toBe(['Failed to update profile. Please try again later.']);
    });

    it('explains when Sonar rejects a phone number type', function () {
        sonar()->failWith('PATCH', ACCOUNT_CONTACT_PATH, 422, 'The Phone Number Type is invalid: fax');

        $this->withSession(customerSession())
            ->from('/portal/profile')
            ->patch('/portal/profile', accountProfileForm())
            ->assertRedirect('/portal/profile')
            ->assertSessionHasInput('email_address', 'ada.lovelace@example.com');

        expect(session('errors')->all())->toBe(['A phone number cannot be saved. Please remove it and try again.']);
    });

    it('does not show the customer the raw Sonar error', function () {
        sonar()->failWith('PATCH', ACCOUNT_CONTACT_PATH, 500, 'SQLSTATE[23000]: internal detail');

        $this->withSession(customerSession())->from('/portal/profile')->patch('/portal/profile', accountProfileForm());

        expect(implode(' ', session('errors')->all()))->not->toContain('SQLSTATE');
    });
});

describe('changing the email address', function () {
    it('requires the current password', function () {
        $this->withSession(customerSession())
            ->from('/portal/profile')
            ->patch('/portal/profile', accountProfileForm(['current_password' => null]))
            ->assertRedirect('/portal/profile')
            ->assertSessionMissing('success');

        expect(session('errors')->all())->toBe(['Current password is incorrect.'])
            ->and(sonar()->requestsTo('PATCH', ACCOUNT_CONTACT_PATH))->toBeEmpty();
    });

    it('is refused when the current password is wrong', function () {
        $this->withSession(customerSession())
            ->from('/portal/profile')
            ->patch('/portal/profile', accountProfileForm(['current_password' => 'not-my-password']))
            ->assertRedirect('/portal/profile')
            ->assertSessionMissing('success');

        expect(session('errors')->all())->toBe(['Current password is incorrect.'])
            ->and(sonar()->requestsTo('PATCH', ACCOUNT_CONTACT_PATH))->toBeEmpty();
    });

    it('is still required on a retry after a wrong password', function () {
        $this->withSession(customerSession())
            ->from('/portal/profile')
            ->patch('/portal/profile', accountProfileForm(['current_password' => 'not-my-password']));

        $this->withSession(customerSession())
            ->from('/portal/profile')
            ->patch('/portal/profile', accountProfileForm(['current_password' => null]))
            ->assertRedirect('/portal/profile')
            ->assertSessionMissing('success');

        expect(session('errors')->all())->toBe(['Current password is incorrect.'])
            ->and(sonar()->requestsTo('PATCH', ACCOUNT_CONTACT_PATH))->toBeEmpty();
    });

    it('checks the current password against the logged in username', function () {
        $this->withSession(customerSession())
            ->patch('/portal/profile', accountProfileForm(['username' => 'someone.else']))
            ->assertRedirect('/portal/profile')
            ->assertSessionHas('success');

        $check = sonar()->requestsTo('POST', '/customer_portal/auth');

        expect($check)->toHaveCount(1)
            ->and($check[0]['body'])->toBe(['username' => SonarApi::USERNAME, 'password' => SonarApi::PASSWORD])
            ->and(sonar()->requestsTo('PATCH', ACCOUNT_CONTACT_PATH))->toHaveCount(1);
    });

    it('is not needed to change other details', function () {
        $this->withSession(customerSession())
            ->patch('/portal/profile', accountProfileForm([
                'email_address' => 'ADA@example.com ',
                'current_password' => null,
            ]))
            ->assertRedirect('/portal/profile')
            ->assertSessionHas('success');

        expect(sonar()->requestsTo('POST', '/customer_portal/auth'))->toBeEmpty()
            ->and(sonar()->requestsTo('PATCH', ACCOUNT_CONTACT_PATH))->toHaveCount(1);
    });

    it('never flashes the current password back to the form', function () {
        sonar()->failWith('PATCH', ACCOUNT_CONTACT_PATH, 422, 'The email address has already been taken.');

        $this->withSession(customerSession())
            ->from('/portal/profile')
            ->patch('/portal/profile', accountProfileForm())
            ->assertRedirect('/portal/profile')
            ->assertSessionHasInput('email_address', 'ada.lovelace@example.com');

        expect(session()->getOldInput())->not->toHaveKey('current_password');
    });
});

it('keeps guests away from the profile', function (string $method, string $uri) {
    $this->call($method, $uri)->assertRedirect('/');

    expect(sonar()->requests())->toBeEmpty();
})->with([
    ['GET', '/portal/profile'],
    ['PATCH', '/portal/profile'],
    ['PATCH', '/portal/profile/password'],
]);
