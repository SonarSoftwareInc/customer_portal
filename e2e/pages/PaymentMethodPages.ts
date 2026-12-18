import type { Locator, Page } from '@playwright/test'
import { Alerts } from './Alerts'
import { CardFields } from './PaymentPage'

/** "Add new card", for a portal that stores cards itself (not through Stripe). */
export class AddCardPage {
    static readonly path = '/portal/billing/payment_methods/credit_card/create'

    readonly form: Locator
    readonly card: CardFields
    readonly autoPay: Locator
    readonly submit: Locator
    readonly errors: Locator

    constructor(private readonly page: Page) {
        this.form = page.locator('#createPaymentMethodForm')
        this.card = new CardFields(this.form)
        this.autoPay = this.form.locator('label[for="auto"]')
        // The page's markup leaves the button outside the <form> element it submits.
        this.submit = page.locator('#createPaymentMethodSubmitButton')
        this.errors = new Alerts(page).errors
    }

    async goto(): Promise<void> {
        await this.page.goto(AddCardPage.path)
    }
}

export class AddBankAccountPage {
    static readonly path = '/portal/billing/payment_methods/bank/create'

    readonly form: Locator
    readonly name: Locator
    readonly accountNumber: Locator
    readonly routingNumber: Locator
    readonly institutionNumber: Locator
    readonly transitNumber: Locator
    readonly accountType: Locator
    readonly line1: Locator
    readonly country: Locator
    readonly city: Locator
    readonly state: Locator
    readonly zip: Locator
    readonly autoPay: Locator
    readonly submit: Locator
    readonly errors: Locator

    constructor(private readonly page: Page) {
        this.form = page.locator('#createPaymentMethodForm')
        this.name = this.form.locator('#name')
        this.accountNumber = this.form.locator('#account_number')
        this.routingNumber = this.form.locator('#routing_number')
        this.institutionNumber = this.form.locator('#institution_number')
        this.transitNumber = this.form.locator('#transit_number')
        this.accountType = this.form.locator('#account_type')
        this.line1 = this.form.locator('#line1')
        this.country = this.form.locator('#country')
        this.city = this.form.locator('#city')
        this.state = this.form.locator('#state')
        this.zip = this.form.locator('#zip')
        this.autoPay = this.form.locator('label[for="auto"]')
        // The page's markup leaves the button outside the <form> element it submits.
        this.submit = page.locator('#createPaymentMethodSubmitButton')
        this.errors = new Alerts(page).errors
    }

    async goto(): Promise<void> {
        await this.page.goto(AddBankAccountPage.path)
    }

    /** Choose a country and wait for the page to load that country's states or provinces. */
    async selectCountry(code: string): Promise<void> {
        const loaded = this.page.waitForResponse((response) =>
            response.url().endsWith(`/portal/billing/subdivisions/${code}`),
        )
        await this.country.selectOption(code)
        await loaded
        await this.state.locator('option').first().waitFor({ state: 'attached' })
    }
}
