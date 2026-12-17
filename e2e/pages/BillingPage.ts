import type { Locator, Page } from '@playwright/test'

export class BillingPage {
    static readonly path = '/portal/billing'

    /**
     * Where a successful login lands. Three routes share the billing index
     * action and the redirect resolves to the last one, /portal/billing/invoices.
     */
    static readonly landingUrl = /\/portal\/billing(\/invoices)?$/

    readonly amountDueCard: Locator
    readonly makePayment: Locator

    constructor(private readonly page: Page) {
        this.amountDueCard = page.locator('.card', { has: page.locator('.badge-soft-danger') })
        this.makePayment = page.locator('a[href$="/portal/billing/payment"]').first()
    }

    async goto(): Promise<void> {
        await this.page.goto(BillingPage.path)
    }
}
