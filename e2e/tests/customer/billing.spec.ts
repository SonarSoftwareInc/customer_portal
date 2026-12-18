import { BillingPage } from '../../pages/BillingPage'
import { expect, test } from '../../support/fixtures'

const ACCOUNT = '/accounts/1001'

/** `count` invoices, newest first, numbered down from 3100. */
function manyInvoices(count: number) {
    return Array.from({ length: count }, (_, index) => ({
        id: 3100 - index,
        date: '2029-12-01',
        due_date: '2030-01-01',
        total_debits: 10,
        remaining_due: 0,
        child_remaining_due: 0,
        void: 0,
    }))
}

test.describe('billing', () => {
    test('shows the amount due from Sonar', async ({ page }) => {
        const billingPage = new BillingPage(page)
        await billingPage.goto()

        await expect(billingPage.amountDueCard).toContainText('$54.99')
        await expect(billingPage.makePayment).toBeVisible()
    })

    test('shows no amount due once the balance is paid', async ({ page, sonar }) => {
        await sonar.respondWith('GET', `${ACCOUNT}/billing_details`, {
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
        const billingPage = new BillingPage(page)
        await billingPage.goto()

        await expect(billingPage.invoiceDownload(3001)).toBeVisible()
        await expect(billingPage.invoiceDownload(3000)).toBeVisible()
        await expect(billingPage.paymentMethod('4242').row).toContainText('12/2099')
    })

    test('reports a Sonar API failure instead of showing a broken page', async ({ page, sonar }) => {
        await sonar.failWith('GET', `${ACCOUNT}/billing_details`)

        const response = await page.goto(BillingPage.path)

        expect(response?.status()).toBe(500)
    })

    test('an invoice downloads as a PDF', async ({ page, sonar }) => {
        const billingPage = new BillingPage(page)
        await billingPage.goto()

        const downloading = page.waitForEvent('download')
        await billingPage.invoiceDownload(3001).click()
        const download = await downloading

        expect(download.suggestedFilename()).toBe('Invoice 3001.pdf')
        const stream = await download.createReadStream()
        const firstBytes = await new Promise<string>((resolve, reject) => {
            stream.once('data', (chunk: Buffer) => resolve(chunk.subarray(0, 5).toString('latin1')))
            stream.once('error', reject)
        })
        expect(firstBytes).toBe('%PDF-')
        expect(await sonar.requestsTo('GET', `${ACCOUNT}/invoices/3001/pdf`)).toHaveLength(1)
    })

    test('an invoice Sonar cannot produce leaves the customer on the billing page with an error', async ({
        page,
        sonar,
    }) => {
        await sonar.failWith('GET', `${ACCOUNT}/invoices/3001/pdf`, 404, 'Invoice not found.')
        const billingPage = new BillingPage(page)
        await billingPage.goto()

        await billingPage.invoiceDownload(3001).click()

        await expect(billingPage.errors).toContainText('Failed to download invoice')
        await expect(page).toHaveURL(BillingPage.landingUrl)
    })

    test('invoices are shown five to a page', async ({ page, sonar }) => {
        await sonar.respondWith('GET', `${ACCOUNT}/invoices`, manyInvoices(7))
        const billingPage = new BillingPage(page)
        await billingPage.goto()

        await expect(billingPage.invoiceRows).toHaveCount(5)
        await expect(billingPage.invoiceDownload(3100)).toBeVisible()
        await expect(billingPage.invoiceDownload(3095)).toHaveCount(0)

        await billingPage.invoicePage(2).click()

        await expect(page).toHaveURL(/\/portal\/billing\/invoices\?page=2$/)
        await expect(billingPage.invoiceRows).toHaveCount(2)
        await expect(billingPage.invoiceDownload(3095)).toBeVisible()
        await expect(billingPage.invoiceDownload(3094)).toBeVisible()

        await billingPage.invoicePage(1).click()
        await expect(billingPage.invoiceDownload(3100)).toBeVisible()
    })

    test('void invoices are left out', async ({ page, sonar }) => {
        await sonar.respondWith('GET', `${ACCOUNT}/invoices`, [
            { ...manyInvoices(1)[0], id: 3200 },
            { ...manyInvoices(1)[0], id: 3201, void: 1 },
        ])
        const billingPage = new BillingPage(page)
        await billingPage.goto()

        await expect(billingPage.invoiceDownload(3200)).toBeVisible()
        await expect(billingPage.invoiceDownload(3201)).toHaveCount(0)
    })

    test('detailed transactions are listed when the portal is set up to show them', async ({
        page,
        sonar,
        settings,
    }) => {
        const billingPage = new BillingPage(page)
        await billingPage.goto()
        await expect(billingPage.transactions).toHaveCount(0)

        await settings.apply({ show_detailed_transactions: 1 })
        await sonar.respondWith('GET', `${ACCOUNT}/transactions/debits`, [
            {
                id: 4001,
                amount: 54.99,
                date: '2029-12-01',
                description: 'Fibre 500 internet',
                taxes: [{ description: 'State sales tax', amount: 2.75 }],
            },
        ])
        await billingPage.goto()

        // Newest first: the charge with its tax on a line of its own, then last month's payment.
        const rows = billingPage.transactions.locator('tbody tr')
        await expect(rows).toHaveCount(3)
        await expect(rows.nth(0)).toContainText('Fibre 500 internet')
        await expect(rows.nth(0)).toContainText('$54.99')
        await expect(rows.nth(1)).toContainText('State sales tax')
        await expect(rows.nth(1)).toContainText('$2.75')
        await expect(rows.nth(2)).toContainText('-$54.99')
    })
})
