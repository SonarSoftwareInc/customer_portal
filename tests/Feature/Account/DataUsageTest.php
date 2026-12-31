<?php

use Tests\Support\SonarApi;

/*
 * Data usage: the usage page and buying extra capacity ("top off").
 */

const ACCOUNT_USAGE_POLICY_PATH = '/accounts/'.SonarApi::ACCOUNT_ID.'/usage_based_billing_policy_details';
const ACCOUNT_USAGE_HISTORY_PATH = '/accounts/'.SonarApi::ACCOUNT_ID.'/data_usage_histories';
const ACCOUNT_TOP_OFF_PATH = '/accounts/'.SonarApi::ACCOUNT_ID.'/top_off';

/** A usage based billing policy with a 100 GB cap that allows buying 10 GB top offs for 5.00. */
function accountUsagePolicy(array $overrides = []): array
{
    return array_merge([
        'has_policy' => true,
        'policy_cap_in_gigabytes' => 100,
        'rollover_available_in_bytes' => 5_000_000_000,
        'purchased_top_off_total_in_bytes' => 10_000_000_000,
        'allow_user_to_purchase_capacity' => true,
        'overage_units_in_gigabytes' => 10,
        'overage_cost' => 5,
    ], $overrides);
}

/** One billing period of usage, in bytes. */
function accountUsagePeriod(string $start, int $billableIn, int $billableOut, int $freeIn = 0, int $freeOut = 0): array
{
    return [
        'start_time' => $start,
        'billable_in_bytes' => $billableIn,
        'billable_out_bytes' => $billableOut,
        'free_in_bytes' => $freeIn,
        'free_out_bytes' => $freeOut,
    ];
}

/** The usage history the page hands to its chart script. */
function accountChartData(string $html): array
{
    expect(preg_match('/var historicalUsage = (.*);/', $html, $matches))->toBe(1);

    return json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
}

beforeEach(function () {
    systemSetting(['data_usage_enabled' => true]);
    refreshApplicationConfig();

    sonar()->respondWith('GET', ACCOUNT_USAGE_POLICY_PATH, accountUsagePolicy());
    sonar()->respondWith('GET', ACCOUNT_USAGE_HISTORY_PATH, [
        accountUsagePeriod('2030-02-01 00:00:00', 40_000_000_000, 17_500_000_000, 2_000_000_000, 1_250_000_000),
        accountUsagePeriod('2030-01-01 00:00:00', 20_000_000_000, 4_000_000_000),
    ]);
    sonar()->respondWith('POST', ACCOUNT_TOP_OFF_PATH, ['success' => true]);
});

describe('the usage page', function () {
    it('shows usage of the current period against the cap', function () {
        // 40 + 17.5 GB used of a 100 GB cap plus 5 GB rollover plus 10 GB of top offs.
        $this->withSession(customerSession())
            ->get('/portal/data_usage')
            ->assertOk()
            ->assertSeeInOrder(['57.5GB', 'aria-valuenow="50"', '115GB'], false)
            ->assertSee('#usage-progressbar { width: 50% }', false);
    });

    it('hands the history to the chart in gigabytes, newest first', function () {
        $html = $this->withSession(customerSession())->get('/portal/data_usage')->assertOk()->getContent();

        expect(accountChartData($html))->toBe([
            ['timestamp' => '2030-02-01T00:00:00+00:00', 'billable' => 57.5, 'free' => 3.25],
            ['timestamp' => '2030-01-01T00:00:00+00:00', 'billable' => 24, 'free' => 0],
        ]);
    });

    it('charts no more than the twelve most recent periods', function () {
        $periods = [];
        for ($month = 13; $month >= 1; $month--) {
            $periods[] = accountUsagePeriod(sprintf('20%02d-01-01 00:00:00', 30 + $month), $month * 1_000_000_000, 0);
        }
        sonar()->respondWith('GET', ACCOUNT_USAGE_HISTORY_PATH, $periods);

        $html = $this->withSession(customerSession())->get('/portal/data_usage')->assertOk()->getContent();
        $chart = accountChartData($html);

        expect($chart)->toHaveCount(12)
            ->and($chart[0]['billable'])->toBe(13)
            ->and($chart[11]['billable'])->toBe(2);
    });

    it('shows only the history when the service has no usage policy', function () {
        sonar()->respondWith('GET', ACCOUNT_USAGE_POLICY_PATH, accountUsagePolicy([
            'has_policy' => false,
            'policy_cap_in_gigabytes' => 0,
            'rollover_available_in_bytes' => 0,
            'purchased_top_off_total_in_bytes' => 0,
            'allow_user_to_purchase_capacity' => false,
        ]));

        $html = $this->withSession(customerSession())
            ->get('/portal/data_usage')
            ->assertOk()
            ->assertDontSee('id="usage-progressbar"', false)
            ->assertDontSee('57.5GB')
            ->getContent();

        expect(accountChartData($html))->toHaveCount(2);
    });

    it('shows an account without any usage or policy', function () {
        // The default fixtures: no policy, no history.
        sonar()->reset();

        $html = $this->withSession(customerSession())
            ->get('/portal/data_usage')
            ->assertOk()
            ->assertDontSee('id="usage-progressbar"', false)
            ->getContent();

        expect(accountChartData($html))->toBe([]);
    });

    it('shows a capped account that has no usage yet', function () {
        sonar()->respondWith('GET', ACCOUNT_USAGE_HISTORY_PATH, []);

        $this->withSession(customerSession())->get('/portal/data_usage')->assertOk();
    });

    it('offers to buy more data only when the policy allows it', function (bool $allowed) {
        sonar()->respondWith('GET', ACCOUNT_USAGE_POLICY_PATH, accountUsagePolicy([
            'allow_user_to_purchase_capacity' => $allowed,
        ]));

        $response = $this->withSession(customerSession())->get('/portal/data_usage')->assertOk();

        $allowed
            ? $response->assertSee('href="http://localhost/portal/data_usage/top_off"', false)
            : $response->assertDontSee('/portal/data_usage/top_off');
    })->with([
        'allowed' => [true],
        'not allowed' => [false],
    ]);

    it('keeps the policy for ten minutes and the history for an hour', function () {
        $visit = fn () => $this->withSession(customerSession())->get('/portal/data_usage')->assertOk();
        $requests = fn () => [
            count(sonar()->requestsTo('GET', ACCOUNT_USAGE_POLICY_PATH)),
            count(sonar()->requestsTo('GET', ACCOUNT_USAGE_HISTORY_PATH)),
        ];

        $visit();
        $visit();
        expect($requests())->toBe([1, 1]);

        $this->travel(11)->minutes();
        $visit();
        expect($requests())->toBe([2, 1]);

        $this->travel(50)->minutes();
        $visit();
        expect($requests())->toBe([3, 2]);
    });

    it('does not show one account the cached usage of another', function () {
        sonar()->respondWith('GET', '/accounts/1002/usage_based_billing_policy_details', accountUsagePolicy());
        sonar()->respondWith('GET', '/accounts/1002/data_usage_histories', [
            accountUsagePeriod('2030-02-01 00:00:00', 11_000_000_000, 0),
        ]);

        $this->withSession(customerSession())->get('/portal/data_usage')->assertSee('57.5GB');

        $this->withSession(otherCustomerSession(['account_id' => 1002]))
            ->get('/portal/data_usage')
            ->assertOk()
            ->assertSee('11GB')
            ->assertDontSee('57.5GB');
    });
});

describe('the top off form', function () {
    it('shows what one top off adds and costs', function () {
        $this->withSession(customerSession())
            ->get('/portal/data_usage/top_off')
            ->assertOk()
            ->assertSee('Your cap will be increased by 10GB and you will be charged $5.00')
            ->assertSee('id="topOffForm"', false)
            ->assertSee('name="quantity"', false);
    });

    it('turns away a customer whose policy does not allow top offs', function () {
        sonar()->respondWith('GET', ACCOUNT_USAGE_POLICY_PATH, accountUsagePolicy([
            'allow_user_to_purchase_capacity' => false,
        ]));

        $this->withSession(customerSession())
            ->from('/portal/data_usage')
            ->get('/portal/data_usage/top_off')
            ->assertRedirect('/portal/data_usage');

        expect(session('errors')->all())->toBe(['Your data service does not allow top off purchases.']);
    });
});

describe('buying a top off', function () {
    it('orders the quantity from Sonar for the logged in account', function () {
        $this->withSession(customerSession())
            ->post('/portal/data_usage/add_top_off', ['quantity' => '3', 'account_id' => 1002])
            ->assertRedirect('/portal/data_usage')
            ->assertSessionHas('success', 'Your capacity for this billing period has been increased!')
            ->assertSessionHasNoErrors();

        $orders = array_values(array_filter(sonar()->requests(), fn (array $request) => $request['method'] === 'POST'));

        expect($orders)->toHaveCount(1)
            ->and($orders[0]['path'])->toBe(ACCOUNT_TOP_OFF_PATH)
            ->and($orders[0]['body'])->toBe(['quantity' => 3]);
    });

    it('accepts the smallest and the largest quantity', function (int $quantity) {
        $this->withSession(customerSession())
            ->post('/portal/data_usage/add_top_off', ['quantity' => $quantity])
            ->assertRedirect('/portal/data_usage')
            ->assertSessionHasNoErrors();

        expect(sonar()->requestsTo('POST', ACCOUNT_TOP_OFF_PATH)[0]['body'])->toBe(['quantity' => $quantity]);
    })->with([1, 100]);

    it('rejects a quantity outside 1 to 100 without ordering anything', function (mixed $quantity) {
        $this->withSession(customerSession())
            ->from('/portal/data_usage/top_off')
            ->post('/portal/data_usage/add_top_off', ['quantity' => $quantity])
            ->assertRedirect('/portal/data_usage/top_off')
            ->assertSessionHasErrors('quantity')
            ->assertSessionMissing('success');

        expect(sonar()->requestsBeyondContact())->toBeEmpty();
    })->with([
        'zero' => [0],
        'negative' => [-1],
        'one more than the limit' => [101],
        'far beyond the limit' => [1_000_000],
        'a fraction' => ['1.5'],
        'not a number' => ['lots'],
        'a list' => [[1, 2]],
    ]);

    it('requires a quantity', function () {
        $this->withSession(customerSession())
            ->from('/portal/data_usage/top_off')
            ->post('/portal/data_usage/add_top_off', [])
            ->assertRedirect('/portal/data_usage/top_off')
            ->assertSessionHasErrors('quantity');

        expect(sonar()->requestsTo('POST', ACCOUNT_TOP_OFF_PATH))->toBeEmpty();
    });

    it('orders nothing when the policy does not allow top offs', function () {
        sonar()->respondWith('GET', ACCOUNT_USAGE_POLICY_PATH, accountUsagePolicy([
            'allow_user_to_purchase_capacity' => false,
        ]));

        $this->withSession(customerSession())
            ->from('/portal/data_usage')
            ->post('/portal/data_usage/add_top_off', ['quantity' => 1])
            ->assertRedirect('/portal/data_usage')
            ->assertSessionMissing('success');

        expect(session('errors')->all())->toBe(['Your data service does not allow top off purchases.'])
            ->and(sonar()->requestsTo('POST', ACCOUNT_TOP_OFF_PATH))->toBeEmpty();
    });

    it('tells the customer when Sonar refuses the order', function () {
        sonar()->failWith('POST', ACCOUNT_TOP_OFF_PATH, 422, 'No valid payment method.');

        $this->withSession(customerSession())
            ->from('/portal/data_usage/top_off')
            ->post('/portal/data_usage/add_top_off', ['quantity' => 2])
            ->assertRedirect('/portal/data_usage/top_off')
            ->assertSessionMissing('success');

        expect(session('errors')->all())->toBe(['Failed to add capacity to your account. Please try again later.']);
    });

    it('shows the new cap straight away afterwards', function () {
        $this->withSession(customerSession())->get('/portal/data_usage')->assertSee('115GB');

        sonar()->respondWith('GET', ACCOUNT_USAGE_POLICY_PATH, accountUsagePolicy([
            'purchased_top_off_total_in_bytes' => 20_000_000_000,
        ]));
        $this->withSession(customerSession())->post('/portal/data_usage/add_top_off', ['quantity' => 1]);

        $this->withSession(customerSession())->get('/portal/data_usage')->assertOk()->assertSee('125GB');
    });

    it('keeps showing the cached cap when Sonar refused the order', function () {
        $this->withSession(customerSession())->get('/portal/data_usage')->assertSee('115GB');

        sonar()->failWith('POST', ACCOUNT_TOP_OFF_PATH, 422);
        $this->withSession(customerSession())->post('/portal/data_usage/add_top_off', ['quantity' => 1]);
        $this->withSession(customerSession())->get('/portal/data_usage')->assertOk();

        expect(sonar()->requestsTo('GET', ACCOUNT_USAGE_POLICY_PATH))->toHaveCount(1);
    });

    it('forgets the cached billing details, which the charge has changed', function () {
        $billingDetails = '/accounts/'.SonarApi::ACCOUNT_ID.'/billing_details';

        $this->withSession(customerSession())->get('/portal/billing')->assertOk();
        $this->withSession(customerSession())->get('/portal/billing')->assertOk();
        expect(sonar()->requestsTo('GET', $billingDetails))->toHaveCount(1);

        $this->withSession(customerSession())->post('/portal/data_usage/add_top_off', ['quantity' => 1]);
        $this->withSession(customerSession())->get('/portal/billing')->assertOk();

        expect(sonar()->requestsTo('GET', $billingDetails))->toHaveCount(2);
    });
});

describe('when data usage is switched off', function () {
    beforeEach(function () {
        systemSetting(['data_usage_enabled' => false]);
        refreshApplicationConfig();
    });

    it('turns the customer back with an explanation and asks Sonar nothing', function (string $method, string $uri) {
        $this->withSession(customerSession())
            ->from('/portal/billing')
            ->call($method, $uri, ['quantity' => 1])
            ->assertRedirect('/portal/billing');

        expect(session('errors')->all())->toBe(['That section is disabled.'])
            ->and(sonar()->requestsBeyondContact())->toBeEmpty();
    })->with([
        'the usage page' => ['GET', '/portal/data_usage'],
        'the top off form' => ['GET', '/portal/data_usage/top_off'],
        'buying a top off' => ['POST', '/portal/data_usage/add_top_off'],
    ]);

    it('explains it in the language the customer chose', function () {
        $this->withSession(customerSession())
            ->withCookie('language', 'fr')
            ->from('/portal/billing')
            ->get('/portal/data_usage')
            ->assertRedirect('/portal/billing');

        expect(session('errors')->all())->toBe(['Cet article est désactivé.']);
    });

    it('leaves data usage out of the navigation', function () {
        $this->withSession(customerSession())
            ->get('/portal/profile')
            ->assertOk()
            ->assertDontSee('/portal/data_usage');
    });
});

it('links to data usage in the navigation when it is on', function () {
    $this->withSession(customerSession())
        ->get('/portal/profile')
        ->assertOk()
        ->assertSee('href="http://localhost/portal/data_usage"', false);
});

it('keeps guests away from data usage', function (string $method, string $uri) {
    $this->call($method, $uri, ['quantity' => 1])->assertRedirect('/');

    expect(sonar()->requests())->toBeEmpty();
})->with([
    ['GET', '/portal/data_usage'],
    ['GET', '/portal/data_usage/top_off'],
    ['POST', '/portal/data_usage/add_top_off'],
]);
