<?php

use Illuminate\Support\Carbon;

require_once __DIR__.'/helpers.php';

/*
 * The billing dashboard (BillingController::index): balances, the past due
 * flag, invoices, payment methods, data usage and FCC broadband labels.
 * The transaction list has its own file.
 */

function billingDashboard(string $uri = '/portal/billing')
{
    return test()->withSession(customerSession())->get($uri);
}

describe('balances', function () {
    it('shows who is logged in and what they owe', function () {
        billingDashboard()
            ->assertOk()
            ->assertSee('Ada Example ( #1001 )')
            ->assertSee('Amount Due')
            ->assertSee('$54.99')
            ->assertDontSee('All paid!');
    });

    it('says everything is paid when nothing is due', function () {
        sonar()->respondWith('GET', billingAccountPath('/billing_details'), billingDetailsPayload([
            'balance_due' => 0,
            'total_balance' => 0,
        ]));

        billingDashboard()->assertOk()->assertSee('All paid!');
    });

    it('shows the total balance less the funds already available on the account', function () {
        sonar()->respondWith('GET', billingAccountPath('/billing_details'), billingDetailsPayload([
            'balance_due' => 120.00,
            'total_balance' => 120.00,
            'available_funds' => 30.50,
        ]));

        billingDashboard()
            ->assertOk()
            ->assertSee('$89.50')
            ->assertViewHas('values', fn (array $values) => $values['balance_minus_funds'] === '89.50'
                && $values['available_funds'] === 30.5);
    });

    it('shows the next bill date and amount', function () {
        sonar()->respondWith('GET', billingAccountPath('/billing_details'), billingDetailsPayload([
            'next_bill_date' => '2031-03-09',
            'next_recurring_charge_amount' => 71.25,
        ]));

        billingDashboard()->assertOk()->assertSee('Mar 9, 2031')->assertSee('$71.25');
    });

    it('says not available when Sonar has no next bill date or amount', function () {
        sonar()->respondWith('GET', billingAccountPath('/billing_details'), billingDetailsPayload([
            'next_bill_date' => null,
            'next_recurring_charge_amount' => null,
        ]));

        $content = billingDashboard()->assertOk()->getContent();

        expect(substr_count($content, 'Not Available'))->toBe(2);
    });

    it('fails when Sonar cannot be reached for the account', function () {
        sonar()->failWith('GET', billingAccountPath());

        billingDashboard()->assertStatus(500);
    });
});

describe('past due flag', function () {
    it('is set according to the unpaid invoices', function (array $invoices, bool $expected) {
        sonar()->respondWith('GET', billingAccountPath('/invoices'), $invoices);

        billingDashboard()
            ->assertOk()
            ->assertViewHas('values', fn (array $values) => $values['payment_past_due'] === $expected);
    })->with([
        'unpaid invoice due in the past' => [[billingInvoicePayload(['due_date' => '2001-01-01'])], true],
        'unpaid invoice due in the future' => [[billingInvoicePayload(['due_date' => '2099-01-01'])], false],
        'paid invoice due in the past' => [[billingInvoicePayload(['due_date' => '2001-01-01', 'remaining_due' => 0])], false],
        'overpaid invoice due in the past' => [[billingInvoicePayload(['due_date' => '2001-01-01', 'remaining_due' => -5])], false],
        'voided unpaid invoice due in the past' => [[billingInvoicePayload(['due_date' => '2001-01-01', 'void' => 1])], false],
        'one overdue invoice among current ones' => [[
            billingInvoicePayload(['id' => 1, 'due_date' => '2099-01-01']),
            billingInvoicePayload(['id' => 2, 'due_date' => '2001-01-01', 'remaining_due' => 0]),
            billingInvoicePayload(['id' => 3, 'due_date' => '2001-01-01']),
        ], true],
        'no invoices' => [[], false],
    ]);

    it('counts an invoice that is due today as past due', function () {
        Carbon::setTestNow('2030-06-15 12:00:00');
        sonar()->respondWith('GET', billingAccountPath('/invoices'), [
            billingInvoicePayload(['due_date' => '2030-06-15']),
        ]);

        billingDashboard()->assertViewHas('values', fn (array $values) => $values['payment_past_due'] === true);
    });

    it('does not count an invoice that is due tomorrow', function () {
        Carbon::setTestNow('2030-06-15 12:00:00');
        sonar()->respondWith('GET', billingAccountPath('/invoices'), [
            billingInvoicePayload(['due_date' => '2030-06-16']),
        ]);

        billingDashboard()->assertViewHas('values', fn (array $values) => $values['payment_past_due'] === false);
    });
});

describe('invoices', function () {
    it('lists each invoice with what remains due and a download link', function () {
        sonar()->respondWith('GET', billingAccountPath('/invoices'), [
            billingInvoicePayload([
                'id' => 3055,
                'date' => '2029-04-02',
                'due_date' => '2029-05-03',
                'remaining_due' => 20.10,
                'child_remaining_due' => 5.05,
            ]),
        ]);

        billingDashboard()
            ->assertOk()
            ->assertSeeInOrder(['Apr 2, 2029', '3055', '$25.15', 'May 3, 2029'])
            ->assertSee('/portal/billing/invoices/3055"', false);
    });

    it('leaves out voided invoices', function () {
        sonar()->respondWith('GET', billingAccountPath('/invoices'), [
            billingInvoicePayload(['id' => 3101, 'void' => 0]),
            billingInvoicePayload(['id' => 3102, 'void' => 1]),
            billingInvoicePayload(['id' => 3103, 'void' => true]),
        ]);

        billingDashboard()
            ->assertOk()
            ->assertSee('/portal/billing/invoices/3101"', false)
            ->assertDontSee('/portal/billing/invoices/3102"', false)
            ->assertDontSee('/portal/billing/invoices/3103"', false);
    });

    it('lists invoices from a Sonar version that does not report whether an invoice is void', function () {
        $invoice = billingInvoicePayload(['id' => 3201]);
        unset($invoice['void']);
        sonar()->respondWith('GET', billingAccountPath('/invoices'), [$invoice]);

        billingDashboard()->assertOk()->assertSee('/portal/billing/invoices/3201"', false);
    });

    it('says so when there are no invoices', function () {
        sonar()->respondWith('GET', billingAccountPath('/invoices'), []);

        billingDashboard()->assertOk()->assertSee('No invoices found.');
    });

    it('does not say there are no invoices when there are some', function () {
        billingDashboard()->assertOk()->assertDontSee('No invoices found.');
    });
});

describe('invoice pagination', function () {
    beforeEach(function () {
        // Seven invoices, 3301 to 3307: five on the first page and two on the second.
        sonar()->respondWith('GET', billingAccountPath('/invoices'), array_map(
            fn (int $id) => billingInvoicePayload(['id' => $id]),
            range(3301, 3307)
        ));
    });

    it('shows five invoices a page with links to the invoice route', function () {
        $response = billingDashboard()->assertOk();

        foreach (range(3301, 3305) as $id) {
            $response->assertSee("/portal/billing/invoices/$id\"", false);
        }
        $response
            ->assertDontSee('/portal/billing/invoices/3306"', false)
            ->assertSee('/portal/billing/invoices?page=2', false);

        expect($response->viewData('invoices')->total())->toBe(7)
            ->and($response->viewData('invoices')->perPage())->toBe(5);
    });

    it('shows the requested page on the invoice route', function () {
        billingDashboard('/portal/billing/invoices?page=2')
            ->assertOk()
            ->assertSee('/portal/billing/invoices/3306"', false)
            ->assertSee('/portal/billing/invoices/3307"', false)
            ->assertDontSee('/portal/billing/invoices/3301"', false);
    });

    it('shows no invoices on a page past the last one', function () {
        $response = billingDashboard('/portal/billing/invoices?page=9')->assertOk();

        expect($response->viewData('invoices')->items())->toBe([]);
    });

    it('ignores the page number on the dashboard and transaction routes', function (string $uri) {
        billingDashboard($uri)
            ->assertOk()
            ->assertSee('/portal/billing/invoices/3301"', false)
            ->assertDontSee('/portal/billing/invoices/3306"', false);
    })->with(['/portal/billing?page=2', '/portal/billing/transaction?page=2']);
});

describe('payment methods', function () {
    it('lists the cards on file with their expiry and the actions for each', function () {
        sonar()->respondWith('GET', billingAccountPath('/payment_methods'), [
            billingCardMethodPayload(['id' => 6001, 'identifier' => '4242', 'expiration_month' => 7, 'expiration_year' => 2098]),
        ]);

        billingDashboard()
            ->assertOk()
            ->assertSee('Credit Cards')
            ->assertSee('4242')
            ->assertSee('7/2098')
            ->assertSee('Enable Autopay')
            ->assertDontSee('Disable Autopay')
            ->assertSee('/portal/billing/payment_methods/6001/toggle_auto"', false)
            ->assertSee('/portal/billing/payment_methods/6001"', false)
            ->assertSee('/portal/billing/payment_methods/credit_card/create"', false);
    });

    it('marks the card used for autopay and offers to turn it off', function () {
        sonar()->respondWith('GET', billingAccountPath('/payment_methods'), [
            billingCardMethodPayload(['auto' => true]),
        ]);

        billingDashboard()
            ->assertOk()
            ->assertSee('Disable Autopay')
            ->assertDontSee('Enable Autopay');
    });

    it('leaves out cards that have expired', function () {
        sonar()->respondWith('GET', billingAccountPath('/payment_methods'), [
            billingCardMethodPayload(['id' => 6001, 'identifier' => '1111', 'expiration_year' => 2099]),
            billingCardMethodPayload(['id' => 6002, 'identifier' => '2222', 'expiration_month' => 1, 'expiration_year' => 2020]),
        ]);

        billingDashboard()
            ->assertOk()
            ->assertSee('/portal/billing/payment_methods/6001"', false)
            ->assertDontSee('/portal/billing/payment_methods/6002"', false);
    });

    it('says so when there are no cards on file', function () {
        sonar()->respondWith('GET', billingAccountPath('/payment_methods'), []);

        billingDashboard()->assertOk()->assertSee('No credit cards on file.');
    });

    it('hides the card section when card payments are turned off', function () {
        config(['customer_portal.enable_credit_card_payments' => false]);

        billingDashboard()
            ->assertOk()
            ->assertDontSee('Credit Cards')
            ->assertDontSee('/portal/billing/payment_methods/credit_card/create"', false);
    });

    it('hides the bank account section unless bank payments are on', function () {
        billingDashboard()
            ->assertOk()
            ->assertDontSee('Bank Accounts')
            ->assertDontSee('/portal/billing/payment_methods/bank/create"', false);
    });

    it('lists bank accounts when bank payments or GoCardless are on', function (string $setting, string $type) {
        config(["customer_portal.$setting" => true]);
        sonar()->respondWith('GET', billingAccountPath('/payment_methods'), [
            billingCardMethodPayload(),
            billingBankMethodPayload(['id' => 6100, 'type' => $type, 'identifier' => '6789']),
        ]);

        billingDashboard()
            ->assertOk()
            ->assertSee('Bank Accounts')
            ->assertSee('****6789')
            ->assertSee('/portal/billing/payment_methods/6100/toggle_auto"', false)
            ->assertSee('/portal/billing/payment_methods/6100"', false)
            ->assertSee('/portal/billing/payment_methods/bank/create"', false);
    })->with([
        'bank payments, echeck' => ['enable_bank_payments', 'echeck'],
        'bank payments, ach' => ['enable_bank_payments', 'ach'],
        'GoCardless, echeck' => ['enable_gocardless', 'echeck'],
    ]);

    it('says so when there are no bank accounts on file', function () {
        config(['customer_portal.enable_bank_payments' => true]);
        sonar()->respondWith('GET', billingAccountPath('/payment_methods'), []);

        billingDashboard()->assertOk()->assertSee('No bank accounts on file.');
    });
});

describe('data usage', function () {
    beforeEach(function () {
        sonar()->respondWith('GET', billingAccountPath('/data_usage_histories'), [
            [
                'start_time' => '2030-01-01 00:00:00',
                'billable_in_bytes' => 40_000_000_000,
                'billable_out_bytes' => 2_340_000_000,
                'free_in_bytes' => 1_000_000_000,
                'free_out_bytes' => 0,
            ],
            [
                'start_time' => '2029-12-01 00:00:00',
                'billable_in_bytes' => 77_000_000_000,
                'billable_out_bytes' => 0,
                'free_in_bytes' => 0,
                'free_out_bytes' => 0,
            ],
        ]);
    });

    it('shows the billable usage of the current period in gigabytes when data usage is on', function () {
        systemSetting(['data_usage_enabled' => true]);

        billingDashboard()
            ->assertOk()
            ->assertSee('Current Data Usage')
            ->assertSee('42.34GB')
            ->assertDontSee('77GB')
            ->assertViewHas('values', fn (array $values) => $values['currentUsage'] === [
                'timestamp' => '2030-01-01T00:00:00+00:00',
                'billable' => 42.34,
                'free' => 1.0,
            ]);
    });

    it('hides the usage when data usage is off', function () {
        systemSetting(['data_usage_enabled' => false]);

        billingDashboard()->assertOk()->assertDontSee('Current Data Usage');
    });

    it('hides the usage when Sonar has no usage history', function () {
        systemSetting(['data_usage_enabled' => true]);
        sonar()->respondWith('GET', billingAccountPath('/data_usage_histories'), []);

        billingDashboard()
            ->assertOk()
            ->assertDontSee('Current Data Usage')
            ->assertViewHas('values', fn (array $values) => $values['currentUsage'] === []);
    });

    it('asks Sonar for the usage based billing policy of the account', function () {
        billingDashboard()->assertOk();

        expect(billingFetchCount('/usage_based_billing_policy_details'))->toBe(1);
    });
});

describe('FCC broadband labels', function () {
    beforeEach(function () {
        // The fixtures give account 1001 company 1 and service 7001.
        $this->label = public_path('assets/fcclabels/label_7001_1.svg');
        file_put_contents($this->label, '<svg xmlns="http://www.w3.org/2000/svg"/>');
    });

    afterEach(function () {
        @unlink($this->label);
    });

    it('shows the label of a data service that has one', function () {
        sonar()->respondWith('GET', '/system/services/7001', ['id' => 7001, 'data_service' => true]);

        billingDashboard()
            ->assertOk()
            ->assertSee('src="/assets/fcclabels/label_7001_1.svg"', false)
            ->assertSee('FCC Broadband Facts')
            ->assertViewHas('svgs', ['/assets/fcclabels/label_7001_1.svg']);
    });

    it('does not show a label for a service that is not a data service', function () {
        sonar()->respondWith('GET', '/system/services/7001', ['id' => 7001, 'data_service' => false]);

        billingDashboard()->assertOk()->assertViewHas('svgs', [])->assertDontSee('FCC Broadband Facts');
    });

    it('does not show a label made for another company', function () {
        sonar()->respondWith('GET', billingAccountPath(), [
            'id' => 1001,
            'name' => 'Ada Example',
            'company_id' => 2,
            'account_status_id' => 1,
        ]);

        billingDashboard()->assertOk()->assertViewHas('svgs', []);

        expect(sonar()->requestsTo('GET', '/system/services/7001'))->toBe([]);
    });

    it('does not show labels for an account without a company', function () {
        sonar()->respondWith('GET', billingAccountPath(), [
            'id' => 1001,
            'name' => 'Ada Example',
            'company_id' => null,
            'account_status_id' => 1,
        ]);

        billingDashboard()->assertOk()->assertViewHas('svgs', []);
    });

    it('does not look up services that have no label file', function () {
        unlink($this->label);

        billingDashboard()->assertOk()->assertViewHas('svgs', []);

        expect(sonar()->requestsTo('GET', '/system/services/7001'))->toBe([]);
    });
});
