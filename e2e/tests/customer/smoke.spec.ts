import { expect, test } from '../../support/fixtures'

const ACCOUNT = '/accounts/1001'

/** Every page a customer can open once all the optional sections are switched on. */
const PAGES = [
    { name: 'billing dashboard', path: '/portal/billing' },
    { name: 'billing dashboard, second page of transactions', path: '/portal/billing/transaction?page=2' },
    { name: 'make a payment', path: '/portal/billing/payment' },
    { name: 'add a credit card', path: '/portal/billing/payment_methods/credit_card/create' },
    { name: 'add a bank account', path: '/portal/billing/payment_methods/bank/create' },
    { name: 'profile', path: '/portal/profile' },
    { name: 'tickets', path: '/portal/tickets' },
    { name: 'new ticket', path: '/portal/tickets/create' },
    { name: 'a ticket', path: '/portal/tickets/8001' },
    { name: 'data usage', path: '/portal/data_usage' },
    { name: 'buy more data', path: '/portal/data_usage/top_off' },
    { name: 'agreements', path: '/portal/agreements' },
]

/*
 * A page can look fine and still be broken: a script the Content Security
 * Policy refuses to run, a stylesheet that is missing, an exception in a page
 * script. These tests open each page with data in every table and fail on
 * anything the browser complains about.
 */
test.describe('every customer page loads cleanly', () => {
    test.beforeEach(async ({ settings, sonar }) => {
        await settings.apply({
            ticketing_enabled: 1,
            data_usage_enabled: 1,
            contracts_enabled: 1,
            bank_payments_enabled: 1,
            show_detailed_transactions: 1,
        })
        await sonar.respondWith('GET', `${ACCOUNT}/usage_based_billing_policy_details`, {
            has_policy: true,
            policy_cap_in_gigabytes: 500,
            rollover_available_in_bytes: 0,
            purchased_top_off_total_in_bytes: 0,
            allow_user_to_purchase_capacity: true,
            overage_units_in_gigabytes: 10,
            overage_cost: 5,
        })
        await sonar.respondWith('GET', `${ACCOUNT}/data_usage_histories`, [
            { start_time: '2029-12-01 00:00:00', billable_in_bytes: 100e9, billable_out_bytes: 25e9, free_in_bytes: 0, free_out_bytes: 0 },
        ])
        await sonar.respondWith('GET', `${ACCOUNT}/transactions/debits`, [
            { id: 4001, amount: 54.99, date: '2029-12-01', description: 'Fibre 500 internet', taxes: [{ description: 'State sales tax', amount: 2.75 }] },
        ])
        await sonar.respondWith('GET', `${ACCOUNT}/payment_methods`, [
            { id: 6001, type: 'credit card', identifier: '4242', expiration_month: 12, expiration_year: 2099, auto: true, name_on_account: 'Ada Example' },
            { id: 6002, type: 'echeck', identifier: '6789', auto: false, name_on_account: 'Ada Example' },
        ])
    })

    for (const { name, path } of PAGES) {
        test(name, async ({ page, browserProblems }) => {
            const response = await page.goto(path)
            await page.waitForLoadState('networkidle')

            expect(response?.status(), `HTTP status of ${path}`).toBe(200)
            expect(new URL(page.url()).pathname, 'the page was not redirected away').toBe(new URL(path, page.url()).pathname)
            expect(browserProblems.unexpected()).toEqual([])
        })
    }

    test.fixme('no page asks the portal for a file that is not there', async ({ page, browserProblems }) => {
        // Known bug: resources/views/layouts/partials/js.blade.php:19 loads
        // /assets/libs/highlight/highlight.pack.min.js on every page; the file
        // shipped in public/assets/libs/highlight/ is highlight.min.js.
        await page.goto('/portal/billing')
        await page.waitForLoadState('networkidle')

        expect(browserProblems.failedRequests).toEqual([])
    })

    test.fixme('the billing dashboard runs no script the Content Security Policy blocks', async ({
        page,
        browserProblems,
    }) => {
        // Known bug: the auto pay and delete buttons of a bank account carry
        // onClick="..." attributes (resources/views/pages/billing/index.blade.php:380,
        // :387 and :396), which the policy blocks. The buttons still submit, but
        // are not disabled against a second click as the credit card ones are.
        await page.goto('/portal/billing')
        await page.waitForLoadState('networkidle')

        expect(browserProblems.cspViolations).toEqual([])
    })
})
