<?php

use App\CreationToken;
use Illuminate\Support\Facades\Mail;
use Tests\Support\SonarApi;

require_once __DIR__.'/Helpers.php';

/*
 * Step one of creating a portal login: the visitor gives an email address, the
 * portal asks Sonar which contact it belongs to and emails that contact a link.
 */

beforeEach(function () {
    authPortalSettings();
    authSkipEmailDnsCheck();
});

function authLookupEmail($test, string $email = 'ada@example.com', string $ip = '127.0.0.1')
{
    return $test->from('/register')
        ->withServerVariables(['REMOTE_ADDR' => $ip])
        ->post('/register', ['email' => $email]);
}

function authEmailLookupRequestCount(): int
{
    return count(sonar()->requestsTo('POST', '/customer_portal/email_lookup'));
}

describe('looking up an email address', function () {
    it('asks Sonar for a contact that has no login yet', function () {
        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult());

        authLookupEmail($this);

        expect(sonar()->requestsTo('POST', '/customer_portal/email_lookup'))->toHaveCount(1)
            ->and(sonar()->requestsTo('POST', '/customer_portal/email_lookup')[0]['body'])
            ->toBe(['email_address' => 'ada@example.com', 'check_if_available' => true]);
    });

    it('returns to the login page with a confirmation', function () {
        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult());

        authLookupEmail($this)
            ->assertRedirect('/')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', trans('root.emailFound'));

        $this->get('/')->assertOk()->assertSee(trans('root.emailFound'));
    });

    it('stores a creation token for the contact Sonar found, with the email in lower case', function () {
        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult(['email_address' => 'Ada@Example.COM']));

        authLookupEmail($this, 'Ada@Example.COM');

        $token = CreationToken::sole();

        expect($token->email)->toBe('ada@example.com')
            ->and((int) $token->account_id)->toBe(SonarApi::ACCOUNT_ID)
            ->and((int) $token->contact_id)->toBe(SonarApi::CONTACT_ID)
            ->and($token->token)->toMatch('/^[A-Za-z0-9]{32}$/');
    });

    it('emails the contact a link to create the account', function () {
        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult());

        authLookupEmail($this);

        $emails = authSentEmails();
        $link = 'https://portal.isp.example/create/'.CreationToken::sole()->token;

        expect($emails)->toHaveCount(1)
            ->and($emails[0]->getTo()[0]->getAddress())->toBe('ada@example.com')
            ->and($emails[0]->getFrom()[0]->getAddress())->toBe('portal@isp.example')
            ->and($emails[0]->getFrom()[0]->getName())->toBe('Example ISP Support')
            ->and($emails[0]->getSubject())->toBe('Example ISP customer portal account creation')
            ->and($emails[0]->getHtmlBody())->toContain("<a href='$link'>$link</a>")
            ->and($emails[0]->getHtmlBody())->toContain(trans('emails.deleteIfNotYou'));
    });

    it('emails the address Sonar has on file, not the one that was typed', function () {
        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult(['email_address' => 'on-file@example.com']));

        authLookupEmail($this, 'typed@example.com');

        expect(authSentEmails()[0]->getTo()[0]->getAddress())->toBe('on-file@example.com')
            ->and(CreationToken::sole()->email)->toBe('on-file@example.com');
    });

    it('writes the email in the language of the visitor', function () {
        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult());

        $this->withCookie('language', 'fr');
        authLookupEmail($this);

        expect(authSentEmails()[0]->getHtmlBody())->toContain(trans('emails.greeting', [], 'fr'))
            ->and(trans('emails.greeting', [], 'fr'))->not->toBe(trans('emails.greeting', [], 'en'));
    });

    it('sends a contact whose email address has changed a link that works with the new one', function () {
        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult(['email_address' => 'old@example.com']));
        authLookupEmail($this, 'old@example.com');
        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult(['email_address' => 'New@example.com']));
        authLookupEmail($this, 'New@example.com');

        expect(CreationToken::sole()->email)->toBe('new@example.com');
    });

    it('replaces the token of a contact that asks again, making the first link useless', function () {
        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult());

        authLookupEmail($this);
        $first = CreationToken::sole()->token;

        authLookupEmail($this);
        $second = CreationToken::sole()->token;

        expect($second)->not->toBe($first)
            ->and(authSentEmails())->toHaveCount(2);

        $this->get("/create/$first")->assertRedirect('/register');
        $this->get("/create/$second")->assertOk();
    });

    it('renews an expired token when the contact asks again', function () {
        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult());

        authLookupEmail($this);
        $this->travel(25)->hours();
        authLookupEmail($this);

        $this->get('/create/'.CreationToken::sole()->token)->assertOk();
    });

    it('keeps separate tokens for separate contacts', function () {
        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult());
        authLookupEmail($this);

        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult([
            'contact_id' => 2002,
            'email_address' => 'grace@example.com',
        ]));
        authLookupEmail($this, 'grace@example.com');

        expect(CreationToken::pluck('email')->all())->toBe(['ada@example.com', 'grace@example.com']);
    });
});

describe('when the lookup fails', function () {
    it('says the email cannot be used, without revealing why', function (int $status, string $sonarMessage) {
        sonar()->failWith('POST', '/customer_portal/email_lookup', $status, $sonarMessage);

        authLookupEmail($this)->assertRedirect('/register')->assertSessionMissing('success');

        expect(authFlashedErrors())->toBe([trans('errors.emailLookupFailed')])
            ->and(CreationToken::count())->toBe(0)
            ->and(authSentEmails())->toBe([]);
    })->with([
        'unknown address' => [404, 'No contact has that email address.'],
        'address already has a login' => [422, 'That contact already has a username.'],
        'Sonar is down' => [500, 'Server error.'],
    ]);

    it('rejects an invalid address before asking Sonar', function (string $email) {
        authLookupEmail($this, $email)
            ->assertRedirect('/register')
            ->assertSessionHasErrors('email');

        expect(authEmailLookupRequestCount())->toBe(0);
    })->with([
        'empty' => [''],
        'not an email address' => ['not-an-email'],
    ]);

    it('rejects an address whose domain cannot receive mail', function () {
        // Without authSkipEmailDnsCheck(): .invalid is reserved and never resolves, with or without a network.
        app()->offsetUnset(App\Http\Requests\LookupEmailRequest::class);

        authLookupEmail($this, 'ada@example.invalid')
            ->assertRedirect('/register')
            ->assertSessionHasErrors('email');

        expect(authEmailLookupRequestCount())->toBe(0);
    });

    it('reports a mail failure and keeps the visitor on the form', function () {
        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult());
        Mail::shouldReceive('send')->once()->andThrow(new Exception('Connection to the mail server failed.'));

        authLookupEmail($this)->assertRedirect('/register')->assertSessionMissing('success');

        expect(authFlashedErrors())->toBe([trans('errors.emailSendFailed')]);
    });

    it('reports a mail failure when no mail server has been set up yet', function () {
        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult());
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => null]);

        authLookupEmail($this)->assertRedirect('/register')->assertSessionMissing('success');

        expect(authFlashedErrors())->toBe([trans('errors.emailSendFailed')]);
    });
});

describe('lookup throttling', function () {
    beforeEach(function () {
        sonar()->failWith('POST', '/customer_portal/email_lookup', 404, 'No contact has that email address.');
    });

    it('stops asking Sonar after eleven failed lookups from one address', function () {
        for ($attempt = 0; $attempt < 11; $attempt++) {
            authLookupEmail($this, "guess$attempt@example.com");
        }

        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult());
        authLookupEmail($this)->assertRedirect('/register')->assertSessionMissing('success');

        expect(authFlashedErrors())->toBe([trans('errors.tooManyFailedLookupAttempts')])
            ->and(authEmailLookupRequestCount())->toBe(11)
            ->and(CreationToken::count())->toBe(0);
    });

    it('does not throttle other client addresses', function () {
        for ($attempt = 0; $attempt < 11; $attempt++) {
            authLookupEmail($this, "guess$attempt@example.com", '203.0.113.7');
        }

        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult());

        authLookupEmail($this, 'ada@example.com', '203.0.113.7')->assertRedirect('/register');
        authLookupEmail($this, 'ada@example.com', '203.0.113.8')->assertRedirect('/');
    });

    it('lifts the throttle two minutes after the first failure', function () {
        for ($attempt = 0; $attempt < 11; $attempt++) {
            authLookupEmail($this, "guess$attempt@example.com");
        }

        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult());

        $this->travel(119)->seconds();
        authLookupEmail($this)->assertRedirect('/register');

        $this->travel(2)->seconds();
        authLookupEmail($this)->assertRedirect('/');
    });

    it('keeps counting failures after a successful lookup', function () {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            authLookupEmail($this, "guess$attempt@example.com");
        }

        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult());
        authLookupEmail($this)->assertRedirect('/');

        sonar()->failWith('POST', '/customer_portal/email_lookup', 404, 'No contact has that email address.');
        authLookupEmail($this, 'guess10@example.com');

        sonar()->respondWith('POST', '/customer_portal/email_lookup', authEmailLookupResult());
        authLookupEmail($this)->assertRedirect('/register');

        expect(authFlashedErrors())->toBe([trans('errors.tooManyFailedLookupAttempts')]);
    });
});
