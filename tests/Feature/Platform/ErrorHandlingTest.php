<?php

use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    config(['app.debug' => false]);

    Route::middleware('web')->group(function () {
        Route::get('/__platform/crash', fn () => throw new RuntimeException('SQLSTATE[HY000] secret-detail in /var/www/html/app/Secret.php'));
        Route::get('/__platform/api-permissions', fn () => throw new RuntimeException('You are not authorized to perform that action'));
        Route::post('/__platform/expired', fn () => throw new TokenMismatchException('CSRF token mismatch.'));
        Route::post('/__platform/validate', fn (Request $request) => $request->validate(['name' => 'required']));
        Route::get('/__platform/abort/{status}', fn (int $status) => abort($status));
    });
});

describe('a page that does not exist', function () {
    it('answers 404 without saying anything about the application', function () {
        $this->get('/no/such/page')
            ->assertNotFound()
            ->assertSee('Not Found')
            ->assertDontSee('NotFoundHttpException')
            ->assertDontSee(base_path())
            ->assertDontSee('vendor/laravel');
    });

    it('answers 404 as JSON to a JSON client', function () {
        $this->getJson('/no/such/page')->assertNotFound()->assertExactJson(['message' => 'The route no/such/page could not be found.']);
    });

    it('answers 405 for a method the route does not support', function () {
        $this->get('/logout')->assertStatus(405)->assertDontSee(base_path());
    });
});

describe('an unexpected error with APP_DEBUG off', function () {
    it('renders the portal error page with status 500', function () {
        $this->get('/__platform/crash')
            ->assertStatus(500)
            ->assertSee(trans('errors.500error'))
            ->assertSee(trans('errors.unexpectedError'));
    });

    it('does not show a stack trace, the exception class or the debug page', function () {
        $this->get('/__platform/crash')
            ->assertStatus(500)
            ->assertDontSee('RuntimeException')
            ->assertDontSee('Stack trace')
            ->assertDontSee('ErrorHandlingTest.php')
            ->assertDontSee('Ignition');
    });

    it('does not show the exception message', function () {
        $this->get('/__platform/crash')
            ->assertStatus(500)
            ->assertDontSee('secret-detail')
            ->assertDontSee('SQLSTATE')
            ->assertDontSee('/var/www/html');
    });

    it('explains a Sonar API permission failure instead of the raw message', function () {
        $this->get('/__platform/api-permissions')
            ->assertStatus(500)
            ->assertSee(trans('errors.apiPermissionsFailure'), false)
            ->assertDontSee('You are not authorized to perform that action');
    });

    it('answers a JSON client with a generic message only', function () {
        $this->getJson('/__platform/crash')
            ->assertStatus(500)
            ->assertExactJson(['message' => 'Server Error']);
    });

    it('still sends the security headers', function () {
        $this->get('/__platform/crash')
            ->assertStatus(500)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy');
    });
});

it('shows the exception to a developer while APP_DEBUG is on', function () {
    config(['app.debug' => true]);

    $this->getJson('/__platform/crash')
        ->assertStatus(500)
        ->assertJsonPath('exception', 'RuntimeException')
        ->assertJsonPath('message', 'SQLSTATE[HY000] secret-detail in /var/www/html/app/Secret.php');
});

describe('an expired form (CSRF token mismatch)', function () {
    it('sends the visitor back to the form with an explanation', function () {
        $this->from('/reset')
            ->post('/__platform/expired')
            ->assertRedirect('/reset')
            ->assertSessionHasErrors();

        expect(session('errors')->all())->toBe([trans('errors.tokenMismatch')]);
    });

    it('explains it in the language the visitor chose', function () {
        $this->withCookie('language', 'es')->from('/reset')->post('/__platform/expired')->assertRedirect('/reset');

        expect(session('errors')->all())->toBe([trans('errors.tokenMismatch', [], 'es')]);
    });

    it('shows the explanation on the page the visitor is sent back to', function () {
        $this->followingRedirects()
            ->from('/reset')
            ->post('/__platform/expired')
            ->assertOk()
            ->assertSee(trans('errors.tokenMismatch'));
    });
});

describe('a failed validation', function () {
    it('sends the visitor back with the input, except passwords', function () {
        $this->from('/register')
            ->post('/__platform/validate', [
                'email' => 'ada@example.com',
                'password' => 'hunter2',
                'password_confirmation' => 'hunter2',
                'current_password' => 'hunter1',
            ])
            ->assertRedirect('/register')
            ->assertSessionHasErrors('name')
            ->assertSessionHasInput('email', 'ada@example.com')
            ->assertSessionMissing('_old_input.password')
            ->assertSessionMissing('_old_input.password_confirmation')
            ->assertSessionMissing('_old_input.current_password');
    });

    it('does not send back a new password, card number, security code or bank account number', function () {
        $this->from('/register')
            ->post('/__platform/validate', [
                'email' => 'ada@example.com',
                'new_password' => 'hunter2',
                'new_password_confirmation' => 'hunter2',
                'cc-number' => '4242 4242 4242 4242',
                'cvc' => '123',
                'account_number' => '000123456789',
            ])
            ->assertRedirect('/register')
            ->assertSessionHasInput('email', 'ada@example.com')
            ->assertSessionMissing('_old_input.new_password')
            ->assertSessionMissing('_old_input.new_password_confirmation')
            ->assertSessionMissing('_old_input.cc-number')
            ->assertSessionMissing('_old_input.cvc')
            ->assertSessionMissing('_old_input.account_number');
    });

    it('does not send back bank routing numbers', function () {
        $this->from('/portal/billing/payment_methods/bank/create')
            ->post('/__platform/validate', [
                'email' => 'ada@example.com',
                'routing_number' => '021000021',
                'routing_number_canadian' => '000101234',
                'institution_number' => '001',
                'transit_number' => '01234',
            ])
            ->assertSessionHasInput('email', 'ada@example.com')
            ->assertSessionMissing('_old_input.routing_number')
            ->assertSessionMissing('_old_input.routing_number_canadian')
            ->assertSessionMissing('_old_input.institution_number')
            ->assertSessionMissing('_old_input.transit_number');
    });

    it('does not send back the settings key or the payment and mail credentials', function () {
        $this->from('/settings')
            ->post('/__platform/validate', [
                'email' => 'ada@example.com',
                'key' => 'settings-key',
                'mail_password' => 'mail-secret',
                'stripe_private_api_key' => 'stripe-secret',
                'paypal_api_client_secret' => 'paypal-secret',
                'go_cardless_access_token' => 'gocardless-secret',
            ])
            ->assertSessionHasInput('email', 'ada@example.com')
            ->assertSessionMissing('_old_input.key')
            ->assertSessionMissing('_old_input.mail_password')
            ->assertSessionMissing('_old_input.stripe_private_api_key')
            ->assertSessionMissing('_old_input.paypal_api_client_secret')
            ->assertSessionMissing('_old_input.go_cardless_access_token');
    });

    it('answers a JSON client with 422 and the errors', function () {
        $this->postJson('/__platform/validate', [])->assertStatus(422)->assertJsonValidationErrors('name');
    });
});

describe('HTTP errors raised by the portal', function () {
    it('renders the status it was given', function (int $status) {
        $this->get('/__platform/abort/'.$status)->assertStatus($status)->assertDontSee(base_path());
    })->with([401, 403, 404, 419, 429]);

    it('renders the maintenance page for a 503', function () {
        $this->get('/__platform/abort/503')->assertStatus(503)->assertSee('Be right back.');
    });
});
