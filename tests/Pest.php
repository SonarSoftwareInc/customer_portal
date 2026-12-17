<?php

use App\SystemSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test case binding
|--------------------------------------------------------------------------
|
| Feature tests boot Laravel and get a freshly migrated in-memory SQLite
| database. Unit tests are plain PHPUnit test cases with no framework: if a
| test needs config(), the container or the database, it is a Feature test.
|
*/

uses(TestCase::class, RefreshDatabase::class)->in('Feature');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * Create the single system_settings row the portal reads its configuration from.
 */
function systemSetting(array $attributes = []): SystemSetting
{
    return SystemSetting::create(array_merge(['id' => 1, 'settings_key' => 'test-settings-key'], $attributes));
}
