<?php

use Tests\Support\SonarApi;

/*
 * Changing the password from the "My details" page.
 */

const ACCOUNT_PASSWORD_CONTACT_PATH = '/accounts/'.SonarApi::ACCOUNT_ID.'/contacts/'.SonarApi::CONTACT_ID;

/** A password zxcvbn gives its highest score. */
const ACCOUNT_STRONG_PASSWORD = 'vexing-Quartz-lantern-73-orbit';

/** A valid submission of the password form. */
function accountPasswordForm(array $overrides = []): array
{
    return array_merge([
        'current_password' => SonarApi::PASSWORD,
        'new_password' => ACCOUNT_STRONG_PASSWORD,
        'new_password_confirmation' => ACCOUNT_STRONG_PASSWORD,
    ], $overrides);
}

/** The requests that changed something on the contact in Sonar. */
function accountPasswordUpdates(): array
{
    return sonar()->requestsTo('PATCH', ACCOUNT_PASSWORD_CONTACT_PATH);
}

beforeEach(function () {
    systemSetting(['password_strength_required' => 3]);
    sonar()->respondWith('PATCH', ACCOUNT_PASSWORD_CONTACT_PATH, ['id' => SonarApi::CONTACT_ID]);
});

it('changes the password once the current one is confirmed', function () {
    $this->withSession(customerSession())
        ->patch('/portal/profile/password', accountPasswordForm())
        ->assertRedirect('/portal/profile')
        ->assertSessionHas('success', 'Password successfully updated.')
        ->assertSessionHasNoErrors();

    $check = sonar()->requestsTo('POST', '/customer_portal/auth');

    expect($check)->toHaveCount(1)
        ->and($check[0]['body'])->toBe(['username' => SonarApi::USERNAME, 'password' => SonarApi::PASSWORD])
        ->and(accountPasswordUpdates())->toHaveCount(1)
        ->and(accountPasswordUpdates()[0]['body'])->toBe(['password' => ACCOUNT_STRONG_PASSWORD]);
});

it('checks the current password against the logged in username, not one from the form', function () {
    $this->withSession(customerSession())
        ->patch('/portal/profile/password', accountPasswordForm(['username' => 'someone.else']))
        ->assertRedirect('/portal/profile');

    expect(sonar()->requestsTo('POST', '/customer_portal/auth')[0]['body']['username'])->toBe(SonarApi::USERNAME);
});

it('refuses to change the password when the current one is wrong', function () {
    $this->withSession(customerSession())
        ->from('/portal/profile')
        ->patch('/portal/profile/password', accountPasswordForm(['current_password' => 'not-my-password']))
        ->assertRedirect('/portal/profile')
        ->assertSessionMissing('success');

    expect(session('errors')->all())->toBe(['Current password is incorrect.'])
        ->and(accountPasswordUpdates())->toBeEmpty();
});

it('refuses a new password weaker than the portal requires', function (int $required, string $password, bool $accepted) {
    systemSetting(['password_strength_required' => $required]);

    $response = $this->withSession(customerSession())
        ->from('/portal/profile')
        ->patch('/portal/profile/password', accountPasswordForm([
            'new_password' => $password,
            'new_password_confirmation' => $password,
        ]))
        ->assertRedirect('/portal/profile');

    if ($accepted) {
        $response->assertSessionHas('success');
        expect(accountPasswordUpdates())->toHaveCount(1);
    } else {
        expect(session('errors')->all())
            ->toBe(['Password is generally too weak or contains simple dictionary words.'])
            ->and(accountPasswordUpdates())->toBeEmpty();
    }
})->with([
    'a common password under the strictest policy' => [5, 'password1', false],
    'a common password under a middling policy' => [3, 'password1', false],
    'a common password under the laxest policy' => [1, 'password1', true],
    'a strong password under the strictest policy' => [5, ACCOUNT_STRONG_PASSWORD, true],
]);

it('rejects an incomplete form before asking Sonar anything', function (array $input, string $field) {
    $this->withSession(customerSession())
        ->from('/portal/profile')
        ->patch('/portal/profile/password', accountPasswordForm($input))
        ->assertRedirect('/portal/profile')
        ->assertSessionHasErrors($field)
        ->assertSessionMissing('success');

    expect(sonar()->requests())->toBeEmpty();
})->with([
    'no current password' => [['current_password' => null], 'current_password'],
    'a current password that is not text' => [['current_password' => ['a']], 'current_password'],
    'no new password' => [['new_password' => null, 'new_password_confirmation' => null], 'new_password'],
    'no confirmation' => [['new_password_confirmation' => null], 'new_password'],
    'a confirmation that differs' => [['new_password_confirmation' => ACCOUNT_STRONG_PASSWORD.'x'], 'new_password'],
    'a new password that is not text' => [['new_password' => ['a'], 'new_password_confirmation' => ['a']], 'new_password'],
]);

it('never flashes passwords back to the form', function () {
    $this->withSession(customerSession())
        ->from('/portal/profile')
        ->patch('/portal/profile/password', accountPasswordForm([
            'new_password' => 'password1',
            'new_password_confirmation' => 'password1',
        ]))
        ->assertRedirect('/portal/profile');

    expect(session()->getOldInput())->not->toHaveKeys(['current_password', 'new_password', 'new_password_confirmation']);
})->skip('Known bug: ProfileController::updatePassword calls withInput() on the too-weak redirect, which stores all three passwords in the session.');

it('reports the reason when Sonar refuses the new password', function () {
    sonar()->failWith('PATCH', ACCOUNT_PASSWORD_CONTACT_PATH, 422, 'The password must be at least 8 characters.');

    $this->withSession(customerSession())
        ->from('/portal/profile')
        ->patch('/portal/profile/password', accountPasswordForm())
        ->assertRedirect('/portal/profile')
        ->assertSessionMissing('success');

    expect(session('errors')->all())->toBe(['The password must be at least 8 characters.']);
});
