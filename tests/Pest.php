<?php

use App\SystemSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SonarApi;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test case binding
|--------------------------------------------------------------------------
|
| Feature tests boot Laravel and get a freshly migrated in-memory SQLite
| database and a fake Sonar API in its default state (which needs Node). Unit tests are plain PHPUnit test cases with no framework: if a
| test needs config(), the container or the database, it is a Feature test.
|
*/

uses(TestCase::class, RefreshDatabase::class)
    ->beforeEach(fn () => SonarApi::instance()->reset())
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * Create the single system_settings row the portal reads its configuration from.
 *
 * The portal copies this row into config() while it boots, which in a test is
 * before the row exists. Call refreshApplicationConfig() afterwards, or set
 * config() directly, when the code under test reads config('customer_portal.*').
 */
function systemSetting(array $attributes = []): SystemSetting
{
    return SystemSetting::updateOrCreate(
        ['id' => 1],
        array_merge(['settings_key' => 'test-settings-key'], $attributes)
    );
}

/**
 * Copy the system_settings row into config() again, as the portal does on boot.
 */
function refreshApplicationConfig(): void
{
    (new App\Providers\AppServiceProvider(app()))->boot();
}

/**
 * The fake Sonar API. See Tests\Support\SonarApi.
 */
function sonar(): SonarApi
{
    return SonarApi::instance();
}

/**
 * The session of a logged in customer: what the portal stores after a
 * successful login. Use as $this->withSession(customerSession())->get(...).
 */
function customerSession(array $user = []): array
{
    return [
        'authenticated' => true,
        'user' => (object) array_merge([
            'account_id' => SonarApi::ACCOUNT_ID,
            'contact_id' => SonarApi::CONTACT_ID,
            'username' => SonarApi::USERNAME,
            'contact_name' => 'Ada Example',
            'email_address' => 'ada@example.com',
        ], $user),
        'credential_change_id' => 0,
    ];
}

/**
 * The session of a customer other than the default one, whose contact the fake Sonar API then also knows.
 */
function otherCustomerSession(array $user): array
{
    $session = customerSession($user);
    $user = $session['user'];

    sonar()->respondWith('GET', "/accounts/{$user->account_id}/contacts/{$user->contact_id}", [
        'id' => $user->contact_id,
        'name' => $user->contact_name,
        'role' => null,
        'email_address' => $user->email_address,
        'username' => $user->username,
        'phone_numbers' => [],
    ]);

    return $session;
}

/**
 * The session of an admin who unlocked /settings with the current settings
 * key: what the portal stores once the key form accepted the key. Creates the
 * settings row when there is none, because without a key nothing can be
 * unlocked. Use as $this->withSession(settingsSession())->get(...).
 */
function settingsSession(): array
{
    $settings = SystemSetting::first() ?? systemSetting();

    return ['settings_authenticated' => $settings->settingsKeyFingerprint()];
}
