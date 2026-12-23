<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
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

    #[DataProvider('languages')]
    public function testApiPermissionsHintIsShownWithAWorkingLink(string $language): void
    {
        $response = $this->withUnencryptedCookie('language', $language)->get('/_test/api-permissions');

        $response->assertStatus(500);
        // The hint links to the readme, so it has to reach the page as HTML, not as escaped text.
        $response->assertSee(trans('errors.apiPermissionsFailure', [], $language), false);
        $response->assertSee('<a href="https://github.com/SonarSoftwareInc/customer_portal/blob/master/README.md#a-note-on-initial-setup">', false);
        $response->assertDontSee(trans('errors.unexpectedError', [], $language));
    }

    public static function languages(): array
    {
        return ['English' => ['en'], 'Spanish' => ['es'], 'French' => ['fr']];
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

    public function testPageIgnoresALanguageCookieThatIsAPath(): void
    {
        // The language becomes part of the path of a translation file. This value leads to the
        // Spanish file, so the page would be in Spanish if the cookie were used as it is.
        $response = $this->withUnencryptedCookie('language', '../lang/es')->get('/_test/runtime-exception');

        $response->assertStatus(500);
        $response->assertSee(trans('errors.unexpectedError', [], 'en'));
        $response->assertDontSee(trans('errors.unexpectedError', [], 'es'));
    }

    public function testPageFallsBackToThePortalLanguageWhenTheDatabaseIsUnavailable(): void
    {
        // A logged-in customer's saved language is read from the database, which may be
        // the very thing that is broken when this page is shown.
        app()->setLocale('es');
        $this->takeDatabaseDown();

        $response = $this->withSession(['user' => (object) ['username' => 'someone']])
            ->get('/_test/database-down');

        $response->assertStatus(500);
        $response->assertSee(trans('errors.unexpectedError', [], 'es'));
        $response->assertDontSee(trans('errors.unexpectedError', [], 'en'));
        $response->assertDontSee('database.sqlite');
    }

    public function testPageUsesTheCookieLanguageWhenTheDatabaseIsUnavailable(): void
    {
        $this->takeDatabaseDown();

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

    /**
     * Point the database at a file that does not exist and close the open connection, so the
     * next query fails as it does when the database is down. The route reads the customer's
     * saved language in its middleware.
     */
    private function takeDatabaseDown(): void
    {
        config(['database.connections.sqlite.database' => '/nonexistent/database.sqlite']);
        DB::purge('sqlite');

        Route::middleware(['web', 'language'])->get('/_test/database-down', function () {
            return 'ok';
        });
    }
}
