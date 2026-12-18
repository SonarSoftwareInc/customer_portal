import type { Locator, Page } from '@playwright/test'
import { Alerts } from './Alerts'

export interface CardDetails {
    name: string
    number: string
    expiration: string
    cvc: string
    line1: string
    city: string
    state: string
    zip: string
}

/** The fields for a credit card, shared by "make a payment" and "add a card". */
export class CardFields {
    readonly name: Locator
    readonly number: Locator
    readonly expiration: Locator
    readonly cvc: Locator
    readonly line1: Locator
    readonly country: Locator
    readonly state: Locator
    readonly city: Locator
    readonly zip: Locator

    constructor(form: Locator) {
        this.name = form.locator('#name')
        this.number = form.locator('#cc-number')
        this.expiration = form.locator('#expirationDate')
        this.cvc = form.locator('#cvc')
        this.line1 = form.locator('#line1')
        this.country = form.locator('#country')
        this.state = form.locator('#state')
        this.city = form.locator('#city')
        this.zip = form.locator('#zip')
    }

    async fill(card: CardDetails): Promise<void> {
        await this.name.fill(card.name)
        await this.number.fill(card.number)
        await this.expiration.fill(card.expiration)
        await this.cvc.fill(card.cvc)
        await this.line1.fill(card.line1)
        await this.city.fill(card.city)
        await this.state.selectOption(card.state)
        await this.zip.fill(card.zip)
    }
}

/** "Make a payment", for a portal that takes cards itself (not through Stripe). */
export class PaymentPage {
    static readonly path = '/portal/billing/payment'
    /** The entry in the payment method list for a card that is not saved yet. */
    static readonly newCard = 'new_card'

    readonly form: Locator
    readonly method: Locator
    readonly amount: Locator
    readonly card: CardFields
    readonly saveForAutoPay: Locator
    readonly submit: Locator
    readonly errors: Locator
    readonly acceptedCards: Locator

    constructor(private readonly page: Page) {
        this.form = page.locator('#paymentForm')
        this.method = this.form.locator('#payment_method')
        this.amount = this.form.locator('#amount')
        this.card = new CardFields(this.form)
        // The checkbox itself is hidden behind a styled toggle; its label is what gets clicked.
        this.saveForAutoPay = this.form.locator('label[for="makeAuto"]')
        this.submit = this.form.locator('#submit_payment')
        this.errors = new Alerts(page).errors
        this.acceptedCards = this.form.locator('.credit-card-images img')
    }

    async goto(): Promise<void> {
        await this.page.goto(PaymentPage.path)
    }

    /** The entry in the payment method list for a saved card or bank account. */
    static savedCard(id: number): string {
        return `${id}_credit_card`
    }
}
