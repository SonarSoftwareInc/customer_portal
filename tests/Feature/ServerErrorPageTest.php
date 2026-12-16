<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class ServerErrorPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The page must stay generic with debug off, which is how the portal runs in production.
        config(['app.debug' => false]);

        Route::get('/_test/query-exception', function () {
            throw new QueryException(
                'sqlite',
                'select * from "system_settings" where "secret_column" = ?',
                ['secret-binding'],
                new RuntimeException('SQLSTATE[HY000]: General error: 1 no such column: secret_column')
            );
        });

        Route::get('/_test/runtime-exception', function () {
            throw new RuntimeException('cURL error 7: Failed to connect to internal-host.example port 443');
        });

        Route::get('/_test/api-permissions', function () {
            throw new RuntimeException('You are not authorized to perform that action');
        });
    }

    public function testDatabaseErrorDetailsAreNotShown(): void
    {
        $response = $this->get('/_test/query-exception');

        $response->assertStatus(500);
        $response->assertSee(trans('errors.500error'));
        $response->assertSee(trans('errors.unexpectedError'));
        $response->assertDontSee('SQLSTATE');
        $response->assertDontSee('system_settings');
        $response->assertDontSee('secret_column');
        $response->assertDontSee('secret-binding');
    }

    public function testOtherExceptionMessagesAreNotShown(): void
    {
        $response = $this->get('/_test/runtime-exception');

        $response->assertStatus(500);
        $response->assertSee(trans('errors.unexpectedError'));
        $response->assertDontSee('cURL error');
        $response->assertDontSee('internal-host.example');
    }

    public function testApiPermissionsHintIsStillShown(): void
    {
        $response = $this->get('/_test/api-permissions');

        $response->assertStatus(500);
        $response->assertSee(trans('errors.apiPermissionsFailure'));
        $response->assertDontSee(trans('errors.unexpectedError'));
    }

    public function testPageUsesTheCustomersLanguage(): void
    {
        foreach (['es', 'fr'] as $language) {
            $response = $this->withUnencryptedCookie('language', $language)->get('/_test/runtime-exception');

            $response->assertStatus(500);
            $response->assertSee(trans('errors.500error', [], $language));
            $response->assertSee(trans('errors.unexpectedError', [], $language));
            $response->assertDontSee(trans('errors.unexpectedError', [], 'en'));
        }
    }

    public function testPageFallsBackToEnglishWhenTheDatabaseIsUnavailable(): void
    {
        // A logged-in customer's saved language is read from the database, which may be
        // the very thing that is broken when this page is shown.
        config([
            'database.connections.sqlite.database' => '/nonexistent/database.sqlite',
            'app.locale' => 'es',
        ]);

        Route::middleware(['web', 'language'])->get('/_test/database-down', function () {
            return 'ok';
        });

        $response = $this->withSession(['user' => (object) ['username' => 'someone']])
            ->get('/_test/database-down');

        $response->assertStatus(500);
        $response->assertSee(trans('errors.unexpectedError', [], 'en'));
        $response->assertDontSee(trans('errors.unexpectedError', [], 'es'));
        $response->assertDontSee('database.sqlite');
    }

    public function testPageUsesTheCookieLanguageWhenTheDatabaseIsUnavailable(): void
    {
        config(['database.connections.sqlite.database' => '/nonexistent/database.sqlite']);

        Route::middleware(['web', 'language'])->get('/_test/database-down', function () {
            return 'ok';
        });

        $response = $this->withSession(['user' => (object) ['username' => 'someone']])
            ->withCookie('language', 'es')
            ->get('/_test/database-down');

        $response->assertStatus(500);
        $response->assertSee(trans('errors.unexpectedError', [], 'es'));
        $response->assertDontSee(trans('errors.unexpectedError', [], 'en'));

        $response = $this->withSession(['user' => (object) ['username' => 'someone']])
            ->withCookie('language', '../../etc')
            ->get('/_test/database-down');

        $response->assertStatus(500);
        $response->assertSee(trans('errors.unexpectedError', [], 'en'));
    }
}
