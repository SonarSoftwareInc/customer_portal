<?php

require_once __DIR__.'/helpers.php';

/*
 * The "recent transactions" list of the billing dashboard, which is built from
 * the account's debits, discounts and payments.
 */

function billingTransactionsPage(string $uri = '/portal/billing')
{
    return test()->withSession(customerSession())->get($uri);
}

function billingDebitPayload(array $overrides = []): array
{
    return array_merge(
        ['id' => 4001, 'amount' => 54.99, 'date' => '2029-12-01', 'taxes' => [], 'description' => 'Fibre 500 internet'],
        $overrides
    );
}

function billingDiscountPayload(array $overrides = []): array
{
    return array_merge(
        ['id' => 4501, 'amount' => 10.00, 'date' => '2029-12-02', 'taxes' => [], 'description' => 'Loyalty credit'],
        $overrides
    );
}

function billingPaymentPayload(array $overrides = []): array
{
    return array_merge(
        ['id' => 5001, 'amount' => 54.99, 'date' => '2029-12-03', 'type' => 'credit card', 'success' => true, 'reversed' => false],
        $overrides
    );
}

function billingServeTransactions(array $debits = [], array $discounts = [], array $payments = []): void
{
    sonar()
        ->respondWith('GET', billingAccountPath('/transactions/debits'), $debits)
        ->respondWith('GET', billingAccountPath('/transactions/discounts'), $discounts)
        ->respondWith('GET', billingAccountPath('/transactions/payments'), $payments);
}

it('hides the transaction list unless detailed transactions are turned on', function () {
    billingTransactionsPage()
        ->assertOk()
        ->assertDontSee('Recent Transactions')
        ->assertDontSee('Fibre 500 internet');
});

describe('with detailed transactions on', function () {
    beforeEach(fn () => config(['customer_portal.show_detailed_transactions' => true]));

    it('lists charges, credits and payments', function () {
        billingServeTransactions(
            [billingDebitPayload(['amount' => 61.11, 'date' => '2029-12-03', 'description' => 'Fibre 500 internet'])],
            [billingDiscountPayload(['amount' => 7.22, 'date' => '2029-12-02', 'description' => 'Loyalty credit'])],
            [billingPaymentPayload(['amount' => 33.44, 'date' => '2029-12-01'])],
        );

        billingTransactionsPage()
            ->assertOk()
            ->assertSee('Recent Transactions')
            ->assertSeeInOrder([
                'Fibre 500 internet', 'Dec 3, 2029', '$61.11',
                'Loyalty credit', 'Dec 2, 2029', '-$7.22',
                'Payment - Thank you!', 'Dec 1, 2029', '-$33.44',
            ])
            ->assertDontSee('-$61.11');
    });

    it('lists the newest transaction first whatever its kind', function () {
        billingServeTransactions(
            [
                billingDebitPayload(['date' => '2029-01-10', 'description' => 'January charge']),
                billingDebitPayload(['date' => '2029-03-10', 'description' => 'March charge']),
            ],
            [billingDiscountPayload(['date' => '2029-02-10', 'description' => 'February credit'])],
            [billingPaymentPayload(['date' => '2029-04-10'])],
        );

        $response = billingTransactionsPage()
            ->assertOk()
            ->assertSeeInOrder(['Payment - Thank you!', 'March charge', 'February credit', 'January charge']);

        expect(array_column($response->viewData('transactions')->items(), 'date'))
            ->toBe(['2029-04-10', '2029-03-10', '2029-02-10', '2029-01-10']);
    });

    it('leaves out payments that failed or were reversed', function () {
        billingServeTransactions([], [], [
            billingPaymentPayload(['id' => 1, 'amount' => 11.11]),
            billingPaymentPayload(['id' => 2, 'amount' => 22.22, 'success' => false]),
            billingPaymentPayload(['id' => 3, 'amount' => 33.33, 'reversed' => true]),
            billingPaymentPayload(['id' => 4, 'amount' => 44.44, 'success' => false, 'reversed' => true]),
        ]);

        $response = billingTransactionsPage()
            ->assertOk()
            ->assertSee('-$11.11')
            ->assertDontSee('$22.22')
            ->assertDontSee('$33.33')
            ->assertDontSee('$44.44');

        expect($response->viewData('transactions')->total())->toBe(1);
    });

    it('records how each payment was made', function () {
        billingServeTransactions([], [], [billingPaymentPayload(['type' => 'echeck'])]);

        $transactions = billingTransactionsPage()->assertOk()->viewData('transactions')->items();

        expect($transactions[0])->toMatchArray(['type' => 'payment', 'payment_type' => 'echeck']);
    });

    it('lists the taxes of a charge under it', function () {
        billingServeTransactions([
            billingDebitPayload([
                'amount' => 50.00,
                'description' => 'Fibre 500 internet',
                'taxes' => [
                    ['description' => 'GST', 'amount' => 2.50],
                    ['description' => 'PST', 'amount' => 3.75],
                ],
            ]),
        ]);

        billingTransactionsPage()
            ->assertOk()
            ->assertSeeInOrder(['Fibre 500 internet', '$50.00', 'Tax (GST)', '$2.50', 'Tax (PST)', '$3.75']);
    });

    it('says so when there are no transactions', function () {
        billingServeTransactions();

        billingTransactionsPage()->assertOk()->assertSee('No transactions found.');
    });

    it('keeps only the 100 newest transactions', function () {
        $debits = array_map(
            fn (int $day) => billingDebitPayload(['id' => $day, 'date' => '2029-01-01', 'description' => "Old charge $day"]),
            range(1, 60)
        );
        $discounts = array_map(
            fn (int $day) => billingDiscountPayload(['id' => $day, 'date' => '2029-06-01', 'description' => "New credit $day"]),
            range(1, 60)
        );
        billingServeTransactions($debits, $discounts, [billingPaymentPayload(['date' => '2029-09-01'])]);

        $transactions = billingTransactionsPage()->assertOk()->viewData('transactions');

        expect($transactions->total())->toBe(100)
            ->and($transactions->lastPage())->toBe(20);

        // The payment and the 60 credits are newer than every charge, so 39 charges make the cut.
        $lastPage = billingTransactionsPage('/portal/billing/transaction?page=20')->viewData('transactions');
        expect(array_unique(array_column($lastPage->items(), 'type')))->toBe(['debit']);
    });

    describe('pagination', function () {
        beforeEach(function () {
            // The beforeEach of the enclosing describe does not run for a nested describe.
            config(['customer_portal.show_detailed_transactions' => true]);

            // Seven charges, newest first: "Charge number 7" down to "Charge number 1".
            billingServeTransactions(array_map(
                fn (int $n) => billingDebitPayload(['id' => $n, 'date' => "2029-01-0$n", 'description' => "Charge number $n"]),
                range(1, 7)
            ));
        });

        it('shows five transactions a page with links to the transaction route', function () {
            billingTransactionsPage()
                ->assertOk()
                ->assertSeeInOrder(['Charge number 7', 'Charge number 6', 'Charge number 5', 'Charge number 4', 'Charge number 3'])
                ->assertDontSee('Charge number 2')
                ->assertSee('/portal/billing/transaction?page=2', false);
        });

        it('shows the requested page on the transaction route', function () {
            billingTransactionsPage('/portal/billing/transaction?page=2')
                ->assertOk()
                ->assertSeeInOrder(['Charge number 2', 'Charge number 1'])
                ->assertDontSee('Charge number 7');
        });

        it('ignores the page number on the dashboard and invoice routes', function (string $uri) {
            billingTransactionsPage($uri)
                ->assertOk()
                ->assertSee('Charge number 7')
                ->assertDontSee('Charge number 2');
        })->with(['/portal/billing?page=2', '/portal/billing/invoices?page=2']);
    });
});
