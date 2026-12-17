import { BillingPage } from '../../pages/BillingPage'
import { DataUsagePage, TopOffPage } from '../../pages/DataUsagePage'
import { expect, test } from '../../support/fixtures'
import type { SonarStub } from '../../support/fixtures'

const ACCOUNT = '/accounts/1001'

/** A 500 GB plan that lets the customer buy 10 GB top-offs at $5 each. */
const POLICY = {
    has_policy: true,
    policy_cap_in_gigabytes: 500,
    rollover_available_in_bytes: 0,
    purchased_top_off_total_in_bytes: 0,
    allow_user_to_purchase_capacity: true,
    overage_units_in_gigabytes: 10,
    overage_cost: 5,
}

/** 125 GB used this month, 250 GB the month before. */
const USAGE = [
    { start_time: '2029-12-01 00:00:00', billable_in_bytes: 100e9, billable_out_bytes: 25e9, free_in_bytes: 0, free_out_bytes: 0 },
    { start_time: '2029-11-01 00:00:00', billable_in_bytes: 200e9, billable_out_bytes: 50e9, free_in_bytes: 0, free_out_bytes: 0 },
]

async function accountWithUsage(sonar: SonarStub, policy: object = POLICY): Promise<void> {
    await sonar.respondWith('GET', `${ACCOUNT}/usage_based_billing_policy_details`, policy)
    await sonar.respondWith('GET', `${ACCOUNT}/data_usage_histories`, USAGE)
}

test.describe('data usage', () => {
    test.beforeEach(async ({ settings }) => {
        await settings.apply({ data_usage_enabled: 1 })
    })

    test('shows this month\'s usage against the cap', async ({ page, sonar }) => {
        await accountWithUsage(sonar)
        const dataUsagePage = new DataUsagePage(page)
        await dataUsagePage.goto()

        await expect(dataUsagePage.currentUsage).toContainText('125GB')
        await expect(dataUsagePage.currentUsage).toContainText('500GB')
        await expect(dataUsagePage.currentUsage.getByRole('progressbar')).toHaveAttribute('aria-valuenow', '25')
        await expect(dataUsagePage.historyChart).toBeVisible()
        await expect(dataUsagePage.buyMoreData).toBeVisible()
    })

    test('the billing dashboard shows this month\'s usage too', async ({ page, sonar }) => {
        await accountWithUsage(sonar)
        await new BillingPage(page).goto()

        await expect(page.locator('.card', { has: page.locator('#usage-progressbar') })).toContainText('125GB')
    })

    test('an account without a usage policy sees its history but no cap', async ({ page }) => {
        const dataUsagePage = new DataUsagePage(page)
        await dataUsagePage.goto()

        await expect(dataUsagePage.currentUsage).toHaveCount(0)
        await expect(dataUsagePage.buyMoreData).toHaveCount(0)
        await expect(dataUsagePage.historyChart).toBeVisible()
    })

    test('a customer buys more data', async ({ page, sonar }) => {
        await accountWithUsage(sonar)
        const dataUsagePage = new DataUsagePage(page)
        await dataUsagePage.goto()
        await dataUsagePage.buyMoreData.click()
        await expect(page).toHaveURL(TopOffPage.path)

        const topOffPage = new TopOffPage(page)
        await expect(topOffPage.summary).toContainText('increased by 10GB and you will be charged $5.00')
        await topOffPage.quantity.fill('3')
        await topOffPage.confirm.click()

        await expect(page).toHaveURL(DataUsagePage.path)
        await expect(dataUsagePage.success).toContainText('Your capacity for this billing period has been increased!')
        expect(await sonar.requestsTo('POST', `${ACCOUNT}/top_off`)).toMatchObject([{ body: { quantity: 3 } }])
    })

    test('the cost shown follows the quantity chosen', async ({ page, sonar }) => {
        test.fixme(
            true,
            'Known bug: the quantity slider and its "+" button update the cost through onchange="..." and ' +
                'onclick="..." attributes (resources/views/pages/data_usage/add_top_off.blade.php:31 and :35), which ' +
                'the Content Security Policy blocks. The page keeps showing the cost of one top-off.',
        )
        await accountWithUsage(sonar)
        const topOffPage = new TopOffPage(page)
        await topOffPage.goto()
        await topOffPage.quantity.fill('3')

        await expect(topOffPage.summary).toContainText('increased by 30GB and you will be charged $15.00')
    })

    test('more data cannot be bought when the plan does not allow it', async ({ page, sonar }) => {
        await accountWithUsage(sonar, { ...POLICY, allow_user_to_purchase_capacity: false })
        const dataUsagePage = new DataUsagePage(page)
        await dataUsagePage.goto()
        await expect(dataUsagePage.buyMoreData).toHaveCount(0)

        await page.goto(TopOffPage.path)

        await expect(dataUsagePage.errors).toContainText('does not allow top off purchases')
        await expect(page).toHaveURL(DataUsagePage.path)
    })
})
