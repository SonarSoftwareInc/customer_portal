<?php

use App\SystemSetting;
use Illuminate\Console\OutputStyle;
use Illuminate\Support\Facades\Artisan;

beforeEach(function () {
    // Migrating the test database leaves a mocked console output bound in the
    // container. Drop it so Artisan::output() holds what the command printed.
    unset($this->app[OutputStyle::class]);
});

it('creates the settings with a random 32 character key on a new portal', function () {
    expect(Artisan::call('sonar:settingskey'))->toBe(0);

    $key = SystemSetting::sole()->settings_key;

    expect($key)->toMatch('/^[A-Za-z0-9]{32}$/')
        ->and(trim(Artisan::output()))->toBe('Settings key is '.$key)
        ->and(SystemSetting::sole()->id)->toBe(1);
});

it('replaces the key and keeps every other setting', function () {
    systemSetting(['settings_key' => 'old-key', 'isp_name' => 'Example Fiber', 'mail_host' => 'smtp.example.com']);

    Artisan::call('sonar:settingskey');

    $settings = SystemSetting::sole();
    expect($settings->settings_key)->not->toBe('old-key')->toHaveLength(32)
        ->and($settings->isp_name)->toBe('Example Fiber')
        ->and($settings->mail_host)->toBe('smtp.example.com');
});

it('generates a different key every time', function () {
    Artisan::call('sonar:settingskey');
    $first = SystemSetting::sole()->settings_key;

    Artisan::call('sonar:settingskey');

    expect(SystemSetting::sole()->settings_key)->not->toBe($first);
});

it('makes the old key useless and the printed key work', function () {
    systemSetting(['settings_key' => 'old-key']);

    Artisan::call('sonar:settingskey');
    $printed = str_replace('Settings key is ', '', trim(Artisan::output()));

    $this->post('/settings/auth', ['key' => 'old-key'])->assertSessionMissing('settings_authenticated');
    $this->post('/settings/auth', ['key' => $printed])
        ->assertRedirect('/settings')
        ->assertSessionHas(settingsSession());
});

it('closes settings sessions that were opened with the old key', function () {
    systemSetting(['settings_key' => 'old-key', 'mail_password' => 'smtp-secret']);
    $this->post('/settings/auth', ['key' => 'old-key'])->assertSessionHas(settingsSession());
    $session = session()->all();
    $this->getJson('/settings/subdivisions/US')->assertOk();

    Artisan::call('sonar:settingskey');

    $this->withSession($session)->getJson('/settings/subdivisions/US')
        ->assertStatus(422)
        ->assertExactJson(['error' => trans('errors.invalidSettingsKey')]);
    $this->withSession($session)->get('/settings')
        ->assertOk()
        ->assertSee('name="key"', false)
        ->assertDontSee('App Configuration')
        ->assertDontSee('smtp-secret');

    expect(sonar()->requests())->toBe([]);
});

it('lets the admin back in with the new key after a rotation', function () {
    systemSetting(['settings_key' => 'old-key']);
    $old = settingsSession();

    Artisan::call('sonar:settingskey');
    $printed = str_replace('Settings key is ', '', trim(Artisan::output()));

    $this->post('/settings/auth', ['key' => $printed])->assertSessionHas(settingsSession());
    $this->getJson('/settings/subdivisions/US')->assertOk();

    expect(settingsSession())->not->toBe($old);
});
