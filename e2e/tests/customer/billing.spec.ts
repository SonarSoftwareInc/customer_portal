import { BillingPage } from '../../pages/BillingPage'
import { expect, test } from '../../support/fixtures'

test.describe('billing', () => {
    test('shows the amount due from Sonar', async ({ page }) => {
        const billingPage = new BillingPage(page)
        await billingPage.goto()

        await expect(billingPage.amountDueCard).toContainText('$54.99')
        await expect(billingPage.makePayment).toBeVisible()
    })

    test('shows no amount due once the balance is paid', async ({ page, sonar }) => {
        await sonar.respondWith('GET', '/accounts/1001/billing_details', {
            balance_due: 0,
            total_balance: 0,
            available_funds: 0,
            next_bill_date: '2030-01-01',
            next_bill_amount: 54.99,
            next_recurring_charge_amount: 54.99,
        })

        const billingPage = new BillingPage(page)
        await billingPage.goto()

        await expect(billingPage.amountDueCard).toHaveCount(0)
    })

    test('lists invoices and saved payment methods', async ({ page }) => {
        await new BillingPage(page).goto()

        await expect(page.locator('a[href$="/portal/billing/invoices/3001"]')).toBeVisible()
        await expect(page.locator('a[href$="/portal/billing/invoices/3000"]')).toBeVisible()
        await expect(page.getByRole('row', { name: /4242/ })).toContainText('12/2099')
    })

    test('reports a Sonar API failure instead of showing a broken page', async ({ page, sonar }) => {
        await sonar.failWith('GET', '/accounts/1001/billing_details')

        const response = await page.goto(BillingPage.path)

        expect(response?.status()).toBe(500)
    })
})
