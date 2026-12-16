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
}
