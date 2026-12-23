<?php

use App\PasswordReset;
use Illuminate\Support\Facades\Mail;
use Tests\Support\SonarApi;

require_once __DIR__.'/Helpers.php';

/*
 * Step one of resetting a password: the visitor gives an email address, the
 * portal asks Sonar which login it belongs to and emails that contact a link.
 */

beforeEach(function () {
    authPortalSettings();
});

function authRequestPasswordReset($test, string $email = 'ada@example.com', string $ip = '127.0.0.1')
{
    return $test->from('/reset')
        ->withServerVariables(['REMOTE_ADDR' => $ip])
        ->post('/reset', ['email' => $email]);
}

describe('requesting a password reset', function () {
    it('asks Sonar for a contact that already has a login', function () {
        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult());

        authRequestPasswordReset($this);

        expect(sonar()->requestsTo('POST', '/customer_portal/email_lookup'))->toHaveCount(1)
            ->and(sonar()->requestsTo('POST', '/customer_portal/email_lookup')[0]['body'])
            ->toBe(['email_address' => 'ada@example.com', 'check_if_available' => false]);
    });

    it('returns to the login page with a confirmation', function () {
        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult());

        authRequestPasswordReset($this)
            ->assertRedirect('/')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', trans('root.resetSent'));

        $this->get('/')->assertOk()->assertSee(trans('root.resetSent'));
    });

    it('stores a reset token for the contact Sonar found', function () {
        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult());

        authRequestPasswordReset($this);

        $reset = PasswordReset::sole();

        expect($reset->email)->toBe('ada@example.com')
            ->and((int) $reset->account_id)->toBe(SonarApi::ACCOUNT_ID)
            ->and((int) $reset->contact_id)->toBe(SonarApi::CONTACT_ID)
            ->and($reset->token)->toMatch('/^[A-Za-z0-9]{32}$/');
    });

    it('emails the contact the username and a reset link', function () {
        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult());

        authRequestPasswordReset($this);

        $emails = authSentEmails();
        $link = 'https://portal.isp.example/reset/'.PasswordReset::sole()->token;

        expect($emails)->toHaveCount(1)
            ->and($emails[0]->getTo()[0]->getAddress())->toBe('ada@example.com')
            ->and($emails[0]->getFrom()[0]->getAddress())->toBe('portal@isp.example')
            ->and($emails[0]->getSubject())->toBe('Example ISP password reset')
            ->and($emails[0]->getHtmlBody())->toContain("<a href=\"$link\">$link</a>")
            ->and($emails[0]->getHtmlBody())->toContain('<b>'.SonarApi::USERNAME.'</b>')
            ->and($emails[0]->getHtmlBody())->toContain('<u>Example ISP</u>');
    });

    it('emails the address Sonar has on file, not the one that was typed', function () {
        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult(['email_address' => 'on-file@example.com']));

        authRequestPasswordReset($this, 'typed@example.com');

        expect(authSentEmails()[0]->getTo()[0]->getAddress())->toBe('on-file@example.com');
    });

    it('sends a contact whose email address has changed a link that works with the new one', function () {
        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult(['email_address' => 'old@example.com']));
        authRequestPasswordReset($this, 'old@example.com');
        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult(['email_address' => 'new@example.com']));
        authRequestPasswordReset($this, 'new@example.com');

        expect(PasswordReset::sole()->email)->toBe('new@example.com');
    });

    it('replaces the token of a contact that asks again, making the first link useless', function () {
        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult());

        authRequestPasswordReset($this);
        $first = PasswordReset::sole()->token;

        authRequestPasswordReset($this);
        $second = PasswordReset::sole()->token;

        expect($second)->not->toBe($first)
            ->and(authSentEmails())->toHaveCount(2);

        $this->get("/reset/$first")->assertRedirect('/');
        $this->get("/reset/$second")->assertOk();
    });
});

describe('when the reset cannot be requested', function () {
    it('says no account has that email address', function (int $status) {
        sonar()->failWith('POST', '/customer_portal/email_lookup', $status, 'Refused by Sonar.');

        authRequestPasswordReset($this)->assertRedirect('/reset')->assertSessionMissing('success');

        expect(authFlashedErrors())->toBe([trans('errors.resetLookupFailed')])
            ->and(PasswordReset::count())->toBe(0)
            ->and(authSentEmails())->toBe([]);
    })->with(['unknown address' => [404], 'contact without a login' => [422], 'Sonar is down' => [500]]);

    it('rejects an invalid address before asking Sonar', function (string $email) {
        authRequestPasswordReset($this, $email)
            ->assertRedirect('/reset')
            ->assertSessionHasErrors('email');

        expect(sonar()->requests())->toBe([]);
    })->with([
        'empty' => [''],
        'not an email address' => ['not-an-email'],
    ]);

    it('reports a mail failure and keeps the visitor on the form', function () {
        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult());
        Mail::shouldReceive('send')->once()->andThrow(new Exception('Connection to the mail server failed.'));

        authRequestPasswordReset($this)->assertRedirect('/reset')->assertSessionMissing('success');

        expect(authFlashedErrors())->toBe([trans('errors.emailSendFailed')]);
    });

    it('reports a mail failure when no mail server has been set up yet', function () {
        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult());
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => null]);

        authRequestPasswordReset($this)->assertRedirect('/reset')->assertSessionMissing('success');

        expect(authFlashedErrors())->toBe([trans('errors.emailSendFailed')]);
    });
});

describe('reset request throttling', function () {
    it('stops asking Sonar after six failed requests from one address', function () {
        sonar()->failWith('POST', '/customer_portal/email_lookup', 404, 'Unknown.');

        for ($attempt = 0; $attempt < 6; $attempt++) {
            authRequestPasswordReset($this, "guess$attempt@example.com");
        }

        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult());
        authRequestPasswordReset($this)->assertRedirect('/reset')->assertSessionMissing('success');

        expect(authFlashedErrors())->toBe([trans('errors.tooManyPasswordResetRequests')])
            ->and(sonar()->requestsTo('POST', '/customer_portal/email_lookup'))->toHaveCount(6)
            ->and(authSentEmails())->toBe([]);
    });

    it('still sends a reset after five failed requests', function () {
        sonar()->failWith('POST', '/customer_portal/email_lookup', 404, 'Unknown.');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            authRequestPasswordReset($this, "guess$attempt@example.com");
        }

        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult());

        authRequestPasswordReset($this)->assertRedirect('/');
    });

    it('lifts the throttle two minutes after the first failure, and only for that client address', function () {
        sonar()->failWith('POST', '/customer_portal/email_lookup', 404, 'Unknown.');

        for ($attempt = 0; $attempt < 6; $attempt++) {
            authRequestPasswordReset($this, "guess$attempt@example.com", '203.0.113.7');
        }

        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult());

        authRequestPasswordReset($this, 'ada@example.com', '203.0.113.8')->assertRedirect('/');
        authRequestPasswordReset($this, 'ada@example.com', '203.0.113.7')->assertRedirect('/reset');

        $this->travel(121)->seconds();

        authRequestPasswordReset($this, 'ada@example.com', '203.0.113.7')->assertRedirect('/');
    });

    it('limits how many reset emails one client address can have sent', function () {
        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult());

        for ($attempt = 0; $attempt < 30; $attempt++) {
            authRequestPasswordReset($this);
        }

        expect(authSentEmails())->toHaveCount(6)
            ->and(authFlashedErrors())->toBe([trans('errors.tooManyPasswordResetRequests')]);
    });
});
