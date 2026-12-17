<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;

/** The messages the array mail transport has "sent" in this test. */
function platformSentMail(): Illuminate\Support\Collection
{
    return app('mailer')->getSymfonyTransport()->messages();
}

describe('schedule', function () {
    it('runs exactly the two hourly maintenance commands', function () {
        $events = collect(app(Schedule::class)->events())
            ->mapWithKeys(fn ($event) => [trim(strrchr($event->command, ' ')) => $event]);

        expect($events->keys()->all())->toBe(['sonar:deleteexpiredtokens', 'cache:prune-stale-tags'])
            ->and($events['sonar:deleteexpiredtokens']->expression)->toBe('0 * * * *')
            ->and($events['cache:prune-stale-tags']->expression)->toBe('0 * * * *');
    });

    it('never starts the token cleanup while the previous run is still going', function () {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_ends_with($event->command, 'sonar:deleteexpiredtokens'));

        expect($event->withoutOverlapping)->toBeTrue();
    });

    it('only schedules commands that exist', function () {
        $commands = array_keys(Artisan::all());

        foreach (app(Schedule::class)->events() as $event) {
            expect($commands)->toContain(trim(strrchr($event->command, ' ')));
        }
    });
});

it('registers the portal commands', function (string $command) {
    expect(Artisan::all())->toHaveKey($command);
})->with([
    'sonar:settingskey',
    'sonar:deleteexpiredtokens',
    'sonar:test:smtp',
    'sonar:test:paypal',
    'inspire',
]);

describe('sonar:test:smtp', function () {
    beforeEach(function () {
        config([
            'customer_portal.from_address' => 'portal@example.com',
            'customer_portal.from_name' => 'Example Fiber',
        ]);
    });

    it('sends the test email to the given address from the configured sender', function () {
        $this->artisan('sonar:test:smtp', ['email' => 'admin@example.org'])
            ->expectsOutput('Test email to admin@example.org sent.')
            ->assertExitCode(0);

        expect(platformSentMail())->toHaveCount(1);

        $email = platformSentMail()->first()->getOriginalMessage();
        expect($email->getTo()[0]->getAddress())->toBe('admin@example.org')
            ->and($email->getFrom()[0]->getAddress())->toBe('portal@example.com')
            ->and($email->getFrom()[0]->getName())->toBe('Example Fiber')
            ->and($email->getSubject())->toBe('Sonar customer portal test email!')
            ->and($email->getHtmlBody())->toContain('This is a test email from the Sonar customer portal.');
    });

    it('refuses an address that is not an email address', function (string $address) {
        $this->artisan('sonar:test:smtp', ['email' => $address])
            ->expectsOutput($address.' is not a valid email address.')
            ->doesntExpectOutputToContain('sent.');

        expect(platformSentMail())->toBeEmpty();
    })->with(['not-an-address', 'admin@', '@example.org', 'admin @example.org']);

    it('requires the address', function () {
        expect(fn () => Artisan::call('sonar:test:smtp'))
            ->toThrow(Symfony\Component\Console\Exception\RuntimeException::class);
    });

    it('reports why the email could not be sent', function () {
        config(['mail.default' => 'a-mailer-that-does-not-exist']);

        $this->artisan('sonar:test:smtp', ['email' => 'admin@example.org'])
            ->expectsOutput('Test email failed with the following: Mailer [a-mailer-that-does-not-exist] is not defined.')
            ->doesntExpectOutputToContain('sent.');
    });

    it('exits with a failure code when the email could not be sent', function () {
        config(['mail.default' => 'a-mailer-that-does-not-exist']);

        $this->artisan('sonar:test:smtp', ['email' => 'admin@example.org'])->assertFailed();
    })->skip('Known bug: sonar:test:smtp exits 0 when sending fails or the address is invalid, so scripts cannot detect the failure.');

    it('reports a missing sender address instead of crashing', function () {
        config(['customer_portal.from_address' => null, 'customer_portal.from_name' => null]);

        $this->artisan('sonar:test:smtp', ['email' => 'admin@example.org'])
            ->expectsOutputToContain('Test email failed with the following:');
    })->skip('Known bug: with no "mail from" address saved, sonar:test:smtp dies with a TypeError because it only catches Exception.');
});

describe('inspire', function () {
    it('prints a quote', function () {
        unset($this->app[Illuminate\Console\OutputStyle::class]);

        expect(Artisan::call('inspire'))->toBe(0)
            ->and(trim(Artisan::output()))->not->toBeEmpty();
    });
});
