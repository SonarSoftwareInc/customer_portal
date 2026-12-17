import type { Locator, Page } from '@playwright/test'
import { Alerts } from './Alerts'

export class BillingPage {
    static readonly path = '/portal/billing'

    /**
     * Where a successful login lands. Three routes share the billing index
     * action and the redirect resolves to the last one, /portal/billing/invoices.
     */
    static readonly landingUrl = /\/portal\/billing(\/invoices)?$/

    readonly amountDueCard: Locator
    readonly makePayment: Locator
    readonly success: Locator
    readonly errors: Locator
    readonly addCard: Locator
    readonly addBankAccount: Locator
    /** The card holding the invoice table and its page links. */
    readonly invoices: Locator
    /** The card holding the detailed transaction table, shown when that setting is on. */
    readonly transactions: Locator

    constructor(private readonly page: Page) {
        const alerts = new Alerts(page)
        this.amountDueCard = page.locator('.card', { has: page.locator('.badge-soft-danger') })
        this.makePayment = page.locator('a[href$="/portal/billing/payment"]').first()
        this.success = alerts.success
        this.errors = alerts.errors
        this.addCard = page.locator('a[href$="/payment_methods/credit_card/create"]')
        this.addBankAccount = page.locator('a[href$="/payment_methods/bank/create"]')
        this.invoices = page.locator('.card', { has: page.locator('.fe-inbox') })
        this.transactions = page.locator('.card', { has: page.locator('.fe-watch') })
    }

    async goto(): Promise<void> {
        await this.page.goto(BillingPage.path)
    }

    /** The link that downloads an invoice as a PDF. */
    invoiceDownload(invoiceId: number): Locator {
        return this.page.locator(`a[href$="/portal/billing/invoices/${invoiceId}"]`)
    }

    /** The rows of the invoice table on the current page. */
    get invoiceRows(): Locator {
        return this.invoices.locator('tbody tr')
    }

    /** A link in the invoice table's pagination, by page number. */
    invoicePage(number: number): Locator {
        return this.invoices.locator('.pagination').getByRole('link', { name: String(number), exact: true })
    }

    /** The table row of a saved card or bank account, found by the digits shown for it. */
    paymentMethod(identifier: string): PaymentMethodRow {
        return new PaymentMethodRow(this.page.getByRole('row', { name: new RegExp(identifier) }))
    }
}

/** One saved payment method on the billing page, with its auto pay and delete buttons. */
export class PaymentMethodRow {
    readonly autoPayBadge: Locator
    readonly toggleAutoPay: Locator
    readonly delete: Locator

    constructor(readonly row: Locator) {
        this.autoPayBadge = row.locator('.badge-soft-success')
        this.toggleAutoPay = row.locator('form[action$="/toggle_auto"] button')
        this.delete = row.locator('form:not([action$="/toggle_auto"]) button')
    }
}
