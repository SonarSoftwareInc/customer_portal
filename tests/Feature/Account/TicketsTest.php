<?php

use Tests\Support\SonarApi;

/*
 * Support tickets: listing, reading, creating and replying.
 */

const ACCOUNT_TICKETS_PATH = '/accounts/'.SonarApi::ACCOUNT_ID.'/tickets';

/** A ticket as Sonar's "tickets of an account" endpoint returns it. */
function accountTicket(array $overrides = []): array
{
    return array_merge([
        'id' => 5001,
        'subject' => 'Router keeps rebooting',
        'type' => 'public',
        'ticket_group_id' => 3,
        'user_id' => null,
        'assignee_id' => SonarApi::ACCOUNT_ID,
        'priority' => 4,
        'open' => true,
        'inbound_email_account_id' => 7,
        'email_address' => 'ada@example.com',
        'last_reply_incoming' => true,
    ], $overrides);
}

/** A reply as Sonar's "replies of a ticket" endpoint returns it. */
function accountTicketReply(array $overrides = []): array
{
    return array_merge([
        'id' => 9001,
        'text' => 'It reboots every evening.',
        'incoming' => true,
        'author' => 'Ada Example',
        'author_email' => 'ada@example.com',
        'created_at' => '2030-03-04 05:06:07',
    ], $overrides);
}

beforeEach(function () {
    systemSetting(['ticketing_enabled' => true, 'isp_name' => 'Example Fibre']);
    refreshApplicationConfig();

    sonar()->respondWith('GET', ACCOUNT_TICKETS_PATH, [
        accountTicket(),
        accountTicket(['id' => 5002, 'subject' => 'Invoice question', 'last_reply_incoming' => false]),
        accountTicket(['id' => 5003, 'subject' => 'Moved house', 'open' => false]),
    ]);
});

describe('the ticket list', function () {
    it('lists the tickets of the logged in account', function () {
        $this->withSession(customerSession())
            ->get('/portal/tickets')
            ->assertOk()
            ->assertSeeInOrder(['Router keeps rebooting', 'Invoice question', 'Moved house'])
            ->assertSee('href="http://localhost/portal/tickets/5001"', false)
            ->assertSee('href="http://localhost/portal/tickets/create"', false);

        $requests = sonar()->requestsTo('GET', ACCOUNT_TICKETS_PATH);

        expect($requests)->toHaveCount(1)
            ->and($requests[0]['query'])->toBe(['page' => '1']);
    });

    it('says who is expected to answer next', function () {
        $html = $this->withSession(customerSession())->get('/portal/tickets')->assertOk()->getContent();

        expect(substr_count($html, 'Waiting for Example Fibre response'))->toBe(1)
            ->and(substr_count($html, 'Awaiting your response'))->toBe(1)
            ->and(substr_count($html, 'Ticket closed'))->toBe(1);
    });

    it('says so when there are no tickets', function () {
        sonar()->respondWith('GET', ACCOUNT_TICKETS_PATH, []);

        $this->withSession(customerSession())
            ->get('/portal/tickets')
            ->assertOk()
            ->assertSee('There are currently no tickets available for viewing.');
    });

    it('hides tickets that are not public', function () {
        sonar()->respondWith('GET', ACCOUNT_TICKETS_PATH, [
            accountTicket(),
            accountTicket(['id' => 5009, 'subject' => 'Internal: customer is in arrears', 'type' => 'internal']),
        ]);

        $this->withSession(customerSession())
            ->get('/portal/tickets')
            ->assertOk()
            ->assertSee('Router keeps rebooting')
            ->assertDontSee('Internal: customer is in arrears')
            ->assertDontSee('/portal/tickets/5009');
    });

    it('escapes HTML in a ticket subject', function () {
        sonar()->respondWith('GET', ACCOUNT_TICKETS_PATH, [
            accountTicket(['subject' => '<script>alert("subject")</script>']),
        ]);

        $this->withSession(customerSession())
            ->get('/portal/tickets')
            ->assertOk()
            ->assertDontSee('<script>alert("subject")</script>', false)
            ->assertSee('&lt;script&gt;alert(&quot;subject&quot;)&lt;/script&gt;', false);
    });

    it('asks Sonar once and then serves the list from the cache for ten minutes', function () {
        $this->withSession(customerSession())->get('/portal/tickets')->assertOk();

        $this->travel(9)->minutes();
        $this->withSession(customerSession())->get('/portal/tickets')->assertOk();
        expect(sonar()->requestsTo('GET', ACCOUNT_TICKETS_PATH))->toHaveCount(1);

        $this->travel(2)->minutes();
        $this->withSession(customerSession())->get('/portal/tickets')->assertOk();
        expect(sonar()->requestsTo('GET', ACCOUNT_TICKETS_PATH))->toHaveCount(2);
    });

    it('does not show one account the cached tickets of another', function () {
        sonar()->respondWith('GET', '/accounts/1002/tickets', [
            accountTicket(['id' => 6001, 'subject' => 'Somebody else\'s problem', 'assignee_id' => 1002]),
        ]);

        $this->withSession(customerSession())->get('/portal/tickets')->assertSee('Router keeps rebooting');

        $this->withSession(otherCustomerSession(['account_id' => 1002]))
            ->get('/portal/tickets')
            ->assertOk()
            ->assertSee('Somebody else\'s problem')
            ->assertDontSee('Router keeps rebooting');
    });
});

describe('reading a ticket', function () {
    beforeEach(function () {
        sonar()->respondWith('GET', '/tickets/5001/ticket_replies', [
            accountTicketReply(),
            accountTicketReply(['id' => 9002, 'text' => 'Please try another power socket.', 'incoming' => false]),
        ]);
    });

    it('shows the subject and the conversation', function () {
        $this->withSession(customerSession())
            ->get('/portal/tickets/5001')
            ->assertOk()
            ->assertSeeInOrder([
                'Router keeps rebooting',
                'You wrote:',
                'Mar 4, 2030',
                'It reboots every evening.',
                'Example Fibre wrote:',
                'Please try another power socket.',
            ])
            ->assertSee('action="http://localhost/portal/tickets/5001/reply"', false);

        expect(sonar()->requestsTo('GET', '/tickets/5001/ticket_replies'))->toHaveCount(1);
    });

    it('shows a ticket nobody has replied to yet', function () {
        sonar()->respondWith('GET', '/tickets/5001/ticket_replies', []);

        $this->withSession(customerSession())
            ->get('/portal/tickets/5001')
            ->assertOk()
            ->assertSee('Router keeps rebooting')
            ->assertDontSee('You wrote:')
            ->assertSee('id="replyForm"', false);
    });

    it('keeps the formatting the ISP put in a reply', function () {
        sonar()->respondWith('GET', '/tickets/5001/ticket_replies', [
            accountTicketReply(['text' => '<p>Try <strong>another</strong> socket.</p>', 'incoming' => false]),
        ]);

        $this->withSession(customerSession())
            ->get('/portal/tickets/5001')
            ->assertOk()
            ->assertSee('<p>Try <strong>another</strong> socket.</p>', false);
    });

    it('does not let script in a reply reach the browser', function (string $text, string $forbidden) {
        sonar()->respondWith('GET', '/tickets/5001/ticket_replies', [accountTicketReply(['text' => $text])]);

        $this->withSession(customerSession())
            ->get('/portal/tickets/5001')
            ->assertOk()
            ->assertDontSee($forbidden, false)
            ->assertSee('Still here');
    })->with([
        'a script element' => ['<p>Still here</p><script>alert("reply")</script>', 'alert("reply")'],
        'an event handler' => ['<p>Still here</p><img src="x" onerror="alert(1)">', 'onerror'],
        'a javascript link' => ['<a href="javascript:alert(1)">Still here</a>', 'javascript:'],
        'a style element' => ['<p>Still here</p><style>body{display:none}</style>', 'display:none'],
        'an inline style' => ['<p style="position:fixed">Still here</p>', 'position:fixed'],
        'a form' => ['<p>Still here</p><form action="https://evil.example"><input name="password"></form>', 'evil.example'],
        'an iframe' => ['<p>Still here</p><iframe src="https://evil.example"></iframe>', '<iframe'],
    ]);

    it('keeps links in a reply and stops them from reaching back to the portal tab', function () {
        sonar()->respondWith('GET', '/tickets/5001/ticket_replies', [
            accountTicketReply(['text' => '<a href="https://status.example.com/outage">Status page</a>']),
        ]);

        $this->withSession(customerSession())
            ->get('/portal/tickets/5001')
            ->assertOk()
            ->assertSee('<a href="https://status.example.com/outage" rel="noopener noreferrer">Status page</a>', false);
    });

    it('shows a very long reply in full', function () {
        $text = '<p>'.str_repeat('All of this matters. ', 2000).'The end.</p>';
        sonar()->respondWith('GET', '/tickets/5001/ticket_replies', [accountTicketReply(['text' => $text])]);

        $this->withSession(customerSession())->get('/portal/tickets/5001')->assertOk()->assertSee('The end.');
    });

    it('escapes HTML in the subject', function () {
        sonar()->respondWith('GET', ACCOUNT_TICKETS_PATH, [
            accountTicket(['subject' => '<script>alert("subject")</script>']),
        ]);

        $this->withSession(customerSession())
            ->get('/portal/tickets/5001')
            ->assertOk()
            ->assertDontSee('<script>alert("subject")</script>', false);
    });

    it('refuses a ticket that is not on the account', function (string $id) {
        // Sonar would happily return these replies: the portal must not ask.
        sonar()->respondWith('GET', '/tickets/7777/ticket_replies', [
            accountTicketReply(['text' => 'A secret of another customer.']),
        ]);

        $this->withSession(customerSession())
            ->get('/portal/tickets/'.$id)
            ->assertRedirect('/portal/tickets');

        expect(session('errors')->all())->toBe(['That is not a valid ticket ID.'])
            ->and(array_filter(sonar()->requests(), fn (array $request) => str_contains($request['path'], 'ticket_replies')))
            ->toBeEmpty();
    })->with([
        'the ticket of another account' => ['7777'],
        'something that is not a number' => ['abc'],
        'a number followed by junk' => ['5001abc'],
    ]);

    it('refuses a ticket on the account that is not public', function () {
        sonar()->respondWith('GET', ACCOUNT_TICKETS_PATH, [
            accountTicket(['id' => 5009, 'type' => 'internal']),
        ]);
        sonar()->respondWith('GET', '/tickets/5009/ticket_replies', [accountTicketReply(['text' => 'Staff only.'])]);

        $this->withSession(customerSession())
            ->get('/portal/tickets/5009')
            ->assertRedirect('/portal/tickets');

        expect(session('errors')->all())->toBe(['That is not a valid ticket ID.'])
            ->and(sonar()->requestsTo('GET', '/tickets/5009/ticket_replies'))->toBeEmpty();
    });

    it('goes back to the list when Sonar cannot return the replies', function () {
        sonar()->failWith('GET', '/tickets/5001/ticket_replies', 404, 'Ticket not found.');

        $this->withSession(customerSession())
            ->get('/portal/tickets/5001')
            ->assertRedirect('/portal/tickets');

        expect(session('errors')->all())->toBe(['That ticket ID was not found.']);
    });

    it('forgets the cached list once a ticket was opened, so new replies show up in it', function (int $status) {
        if ($status >= 400) {
            sonar()->failWith('GET', '/tickets/5001/ticket_replies', $status);
        }

        $this->withSession(customerSession())->get('/portal/tickets')->assertOk();
        $this->withSession(customerSession())->get('/portal/tickets/5001');
        $this->withSession(customerSession())->get('/portal/tickets')->assertOk();

        expect(sonar()->requestsTo('GET', ACCOUNT_TICKETS_PATH))->toHaveCount(2);
    })->with([
        'the ticket was shown' => [200],
        'the replies could not be loaded' => [500],
    ]);
});

describe('creating a ticket', function () {
    beforeEach(function () {
        sonar()->respondWith('POST', '/tickets', ['id' => 5100]);
        sonar()->respondWith('POST', '/tickets/5100/ticket_replies', ['id' => 9100]);
    });

    it('shows the form', function () {
        $this->withSession(customerSession())
            ->get('/portal/tickets/create')
            ->assertOk()
            ->assertSee('id="ticketForm"', false)
            ->assertSee('name="subject"', false)
            ->assertSee('name="description"', false);
    });

    it('sends a customer without an email address to their profile first', function () {
        $this->withSession(otherCustomerSession(['email_address' => null]))
            ->get('/portal/tickets/create')
            ->assertRedirect('/portal/profile');

        expect(session('errors')->all())->toBe(['You must set your email address before you can create a ticket.']);
    });

    it('creates the ticket in Sonar with the description as its first reply', function () {
        config([
            'customer_portal.ticket_group_id' => 3,
            'customer_portal.ticket_priority' => 2,
            'customer_portal.inbound_email_account_id' => 7,
        ]);

        $this->withSession(customerSession())
            ->post('/portal/tickets', ['subject' => '  No signal  ', 'description' => 'Since this morning.'])
            ->assertRedirect('/portal/tickets')
            ->assertSessionHas('success', 'Ticket successfully created.')
            ->assertSessionHasNoErrors();

        $created = sonar()->requestsTo('POST', '/tickets');
        $replies = sonar()->requestsTo('POST', '/tickets/5100/ticket_replies');

        expect($created)->toHaveCount(1)
            ->and($created[0]['body'])->toMatchArray([
                'subject' => 'No signal',
                'type' => 'public',
                'assignee' => 'accounts',
                'assignee_id' => SonarApi::ACCOUNT_ID,
                'email_address' => 'ada@example.com',
                'ticket_group_id' => 3,
                'priority' => 2,
                'inbound_email_account_id' => 7,
            ])
            ->and($replies)->toHaveCount(1)
            ->and($replies[0]['body'])->toBe([
                'text' => 'Since this morning.',
                'incoming' => true,
                'author' => 'Ada Example',
                'author_email' => 'ada@example.com',
            ]);
    });

    it('uses the ticket group, priority and inbound mailbox from the portal settings', function () {
        systemSetting(['ticket_group_id' => 11, 'ticket_priority' => 1, 'inbound_email_account_id' => 12]);
        refreshApplicationConfig();

        $this->withSession(customerSession())
            ->post('/portal/tickets', ['subject' => 'No signal', 'description' => 'Since this morning.'])
            ->assertRedirect('/portal/tickets');

        expect(sonar()->requestsTo('POST', '/tickets')[0]['body'])->toMatchArray([
            'ticket_group_id' => 11,
            'priority' => 1,
            'inbound_email_account_id' => 12,
        ]);
    });

    it('files the ticket under the logged in account, whatever the form says', function () {
        $this->withSession(customerSession())
            ->post('/portal/tickets', [
                'subject' => 'No signal',
                'description' => 'Since this morning.',
                'account_id' => 1002,
                'assignee_id' => 1002,
                'email_address' => 'mallory@example.com',
            ])
            ->assertRedirect('/portal/tickets');

        expect(sonar()->requestsTo('POST', '/tickets')[0]['body'])->toMatchArray([
            'assignee_id' => SonarApi::ACCOUNT_ID,
            'email_address' => 'ada@example.com',
        ]);
    });

    it('sends markup in the description to Sonar as the customer typed it', function () {
        $this->withSession(customerSession())
            ->post('/portal/tickets', ['subject' => 'No signal', 'description' => '<b>Since</b> this morning.'])
            ->assertRedirect('/portal/tickets');

        expect(sonar()->requestsTo('POST', '/tickets/5100/ticket_replies')[0]['body']['text'])
            ->toBe('<b>Since</b> this morning.');
    });

    it('forgets the cached list so the new ticket shows up', function () {
        $this->withSession(customerSession())->get('/portal/tickets')->assertOk();
        $this->withSession(customerSession())
            ->post('/portal/tickets', ['subject' => 'No signal', 'description' => 'Since this morning.']);
        $this->withSession(customerSession())->get('/portal/tickets')->assertOk();

        expect(sonar()->requestsTo('GET', ACCOUNT_TICKETS_PATH))->toHaveCount(2);
    });

    it('rejects an incomplete ticket without calling Sonar', function (array $input, string $field) {
        $this->withSession(customerSession())
            ->from('/portal/tickets/create')
            ->post('/portal/tickets', $input)
            ->assertRedirect('/portal/tickets/create')
            ->assertSessionHasErrors($field)
            ->assertSessionMissing('success');

        expect(sonar()->requestsBeyondContact())->toBeEmpty();
    })->with([
        'no subject' => [['description' => 'Since this morning.'], 'subject'],
        'a blank subject' => [['subject' => '   ', 'description' => 'Since this morning.'], 'subject'],
        'a subject that is not text' => [['subject' => ['a'], 'description' => 'Since this morning.'], 'subject'],
        'no description' => [['subject' => 'No signal'], 'description'],
        'a blank description' => [['subject' => 'No signal', 'description' => ' '], 'description'],
        'a description that is not text' => [['subject' => 'No signal', 'description' => ['a']], 'description'],
    ]);

    it('tells the customer when Sonar fails, and keeps what they typed', function (string $failingEndpoint) {
        sonar()->failWith('POST', $failingEndpoint, 500, 'SQLSTATE: internal detail');

        $this->withSession(customerSession())
            ->from('/portal/tickets/create')
            ->post('/portal/tickets', ['subject' => 'No signal', 'description' => 'Since this morning.'])
            ->assertRedirect('/portal/tickets/create')
            ->assertSessionHasInput('subject', 'No signal')
            ->assertSessionHasInput('description', 'Since this morning.')
            ->assertSessionMissing('success');

        expect(session('errors')->all())->toBe(['Failed to create ticket. Please try again later.']);
    })->with([
        'creating the ticket' => ['/tickets'],
        'posting the description' => ['/tickets/5100/ticket_replies'],
    ]);

    it('does not create a ticket for a customer whose email address is unusable', function (?string $email) {
        $this->withSession(otherCustomerSession(['email_address' => $email]))
            ->from('/portal/tickets/create')
            ->post('/portal/tickets', ['subject' => 'No signal', 'description' => 'Since this morning.'])
            ->assertRedirect('/portal/tickets/create');

        expect(session('errors')->all())->toBe(['Failed to create ticket. Please try again later.'])
            ->and(sonar()->requestsBeyondContact())->toBeEmpty();
    })->with([
        'none' => [null],
        'malformed' => ['not-an-email'],
    ]);
});

describe('replying to a ticket', function () {
    beforeEach(function () {
        sonar()->respondWith('PATCH', '/tickets/5003', accountTicket(['id' => 5003]));
        sonar()->respondWith('POST', '/tickets/5003/ticket_replies', ['id' => 9200]);
    });

    it('reopens the ticket and posts the reply', function () {
        $this->withSession(customerSession())
            ->from('/portal/tickets/5003')
            ->post('/portal/tickets/5003/reply', ['reply' => 'It happened again.'])
            ->assertRedirect('/portal/tickets/5003')
            ->assertSessionHas('success', 'Ticket reply successfully submitted.')
            ->assertSessionHasNoErrors();

        $reopened = sonar()->requestsTo('PATCH', '/tickets/5003');
        $replies = sonar()->requestsTo('POST', '/tickets/5003/ticket_replies');

        expect($reopened)->toHaveCount(1)
            ->and($reopened[0]['body'])->toBe(['open' => true])
            ->and($replies)->toHaveCount(1)
            ->and($replies[0]['body'])->toBe([
                'text' => 'It happened again.',
                'incoming' => true,
                'author' => 'Ada Example',
                'author_email' => 'ada@example.com',
            ]);
    });

    it('still posts the reply when the ticket cannot be reopened', function () {
        sonar()->failWith('PATCH', '/tickets/5003', 500);

        $this->withSession(customerSession())
            ->from('/portal/tickets/5003')
            ->post('/portal/tickets/5003/reply', ['reply' => 'It happened again.'])
            ->assertRedirect('/portal/tickets/5003')
            ->assertSessionHas('success');

        expect(sonar()->requestsTo('POST', '/tickets/5003/ticket_replies'))->toHaveCount(1);
    });

    it('refuses to reply to a ticket that is not on the account', function (string $id) {
        sonar()->respondWith('POST', '/tickets/7777/ticket_replies', ['id' => 9300]);

        $this->withSession(customerSession())
            ->from('/portal/tickets')
            ->post("/portal/tickets/$id/reply", ['reply' => 'Let me in.'])
            ->assertRedirect('/portal/tickets')
            ->assertSessionMissing('success');

        expect(session('errors')->all())->toBe(['That is not a valid ticket ID.'])
            ->and(array_filter(sonar()->requests(), fn (array $request) => $request['method'] !== 'GET'))->toBeEmpty();
    })->with([
        'the ticket of another account' => ['7777'],
        'something that is not a number' => ['abc'],
    ]);

    it('refuses to reply to a ticket on the account that is not public', function () {
        sonar()->respondWith('GET', ACCOUNT_TICKETS_PATH, [accountTicket(['id' => 5009, 'type' => 'internal'])]);
        sonar()->respondWith('POST', '/tickets/5009/ticket_replies', ['id' => 9300]);

        $this->withSession(customerSession())
            ->from('/portal/tickets')
            ->post('/portal/tickets/5009/reply', ['reply' => 'Let me in.'])
            ->assertRedirect('/portal/tickets');

        expect(session('errors')->all())->toBe(['That is not a valid ticket ID.'])
            ->and(sonar()->requestsTo('POST', '/tickets/5009/ticket_replies'))->toBeEmpty();
    });

    it('rejects an empty reply without calling Sonar', function (array $input) {
        $this->withSession(customerSession())
            ->from('/portal/tickets/5003')
            ->post('/portal/tickets/5003/reply', $input)
            ->assertRedirect('/portal/tickets/5003')
            ->assertSessionHasErrors('reply')
            ->assertSessionMissing('success');

        expect(sonar()->requestsBeyondContact())->toBeEmpty();
    })->with([
        'no reply' => [[]],
        'a blank reply' => [['reply' => '   ']],
        'a reply that is not text' => [['reply' => ['a']]],
    ]);

    it('tells the customer when Sonar does not accept the reply', function () {
        sonar()->failWith('POST', '/tickets/5003/ticket_replies', 500, 'SQLSTATE: internal detail');

        $this->withSession(customerSession())
            ->from('/portal/tickets/5003')
            ->post('/portal/tickets/5003/reply', ['reply' => 'It happened again.'])
            ->assertRedirect('/portal/tickets/5003')
            ->assertSessionMissing('success');

        expect(session('errors')->all())->toBe(['Failed to post reply. Please try again later.']);
    });

    it('does not post a reply for a customer whose email address is unusable', function () {
        $this->withSession(otherCustomerSession(['email_address' => null]))
            ->from('/portal/tickets/5003')
            ->post('/portal/tickets/5003/reply', ['reply' => 'It happened again.'])
            ->assertRedirect('/portal/tickets/5003');

        expect(session('errors')->all())->toBe(['Failed to post reply. Please try again later.'])
            ->and(sonar()->requestsTo('POST', '/tickets/5003/ticket_replies'))->toBeEmpty();
    });
});

describe('when ticketing is switched off', function () {
    beforeEach(function () {
        systemSetting(['ticketing_enabled' => false]);
        refreshApplicationConfig();
    });

    it('turns the customer back with an explanation and asks Sonar nothing', function (string $method, string $uri) {
        $this->withSession(customerSession())
            ->from('/portal/billing')
            ->call($method, $uri, ['subject' => 'No signal', 'description' => 'Since this morning.', 'reply' => 'Hi'])
            ->assertRedirect('/portal/billing');

        expect(session('errors')->all())->toBe(['That section is disabled.'])
            ->and(sonar()->requestsBeyondContact())->toBeEmpty();
    })->with([
        'the list' => ['GET', '/portal/tickets'],
        'the form' => ['GET', '/portal/tickets/create'],
        'creating a ticket' => ['POST', '/portal/tickets'],
        'a ticket' => ['GET', '/portal/tickets/5001'],
        'replying' => ['POST', '/portal/tickets/5001/reply'],
    ]);

    it('leaves tickets out of the navigation', function () {
        $this->withSession(customerSession())
            ->get('/portal/profile')
            ->assertOk()
            ->assertDontSee('/portal/tickets');
    });
});

it('links to tickets in the navigation when ticketing is on', function () {
    $this->withSession(customerSession())
        ->get('/portal/profile')
        ->assertOk()
        ->assertSee('href="http://localhost/portal/tickets"', false);
});

it('keeps guests away from tickets', function (string $method, string $uri) {
    $this->call($method, $uri)->assertRedirect('/');

    expect(sonar()->requests())->toBeEmpty();
})->with([
    ['GET', '/portal/tickets'],
    ['GET', '/portal/tickets/create'],
    ['POST', '/portal/tickets'],
    ['GET', '/portal/tickets/5001'],
    ['POST', '/portal/tickets/5001/reply'],
]);
