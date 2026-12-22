import { BillingPage } from '../../pages/BillingPage'
import { PaymentPage, type CardDetails } from '../../pages/PaymentPage'
import { expect, test } from '../../support/fixtures'

const ACCOUNT = '/accounts/1001'
const SAVED_CARD_ID = 6001

/** A test card number that passes the card number check; it belongs to no one. */
const NEW_CARD: CardDetails = {
    name: 'Ada Example',
    number: '4111 1111 1111 1111',
    expiration: '12 / 2099',
    cvc: '123',
    line1: '1 Example Street',
    city: 'Milwaukee',
    state: 'WI',
    zip: '53202',
}

test.describe('making a payment', () => {
    test('the payment page offers the saved card and the amount due', async ({ page }) => {
        const billingPage = new BillingPage(page)
        await billingPage.goto()
        await billingPage.makePayment.click()
        await expect(page).toHaveURL(PaymentPage.path)

        const paymentPage = new PaymentPage(page)
        await expect(paymentPage.method.locator('option')).toHaveText([
            /Pay using card ending \*{4}4242 \(12 \/ 2099\)/,
            /Pay with new credit card/,
        ])
        await expect(paymentPage.method).toHaveValue(PaymentPage.savedCard(SAVED_CARD_ID))
        await expect(paymentPage.amount).toHaveValue('54.99')
        // Nothing about a new card is asked for while a saved card is selected.
        await expect(paymentPage.card.number).toBeHidden()
        await expect(paymentPage.submit).toBeEnabled()
    })

    test('a customer pays the amount due with a saved card', async ({ page, sonar }) => {
        const paymentPage = new PaymentPage(page)
        await paymentPage.goto()
        await paymentPage.submit.click()

        await expect(page).toHaveURL(BillingPage.landingUrl)
        await expect(new BillingPage(page).success).toContainText('Payment successfully processed.')

        const payments = await sonar.requestsTo('POST', `${ACCOUNT}/transactions/payments`)
        expect(payments).toMatchObject([
            {
                body: {
                    payment_method_id: SAVED_CARD_ID,
                    amount: '54.99',
                    auto_apply: true,
                    email_payment_receipt: true,
                },
            },
        ])
        // Sonar uses this id to recognise a payment that is submitted twice.
        expect((payments[0].body as { payment_tracker_id: string }).payment_tracker_id).toBeTruthy()
    })

    test('a customer pays a different amount', async ({ page, sonar }) => {
        const paymentPage = new PaymentPage(page)
        await paymentPage.goto()
        await paymentPage.amount.fill('20')
        await paymentPage.submit.click()

        await expect(new BillingPage(page).success).toContainText('Payment successfully processed.')
        expect(await sonar.requestsTo('POST', `${ACCOUNT}/transactions/payments`)).toMatchObject([
            { body: { payment_method_id: SAVED_CARD_ID, amount: '20' } },
        ])
    })

    test('a customer pays with a new card without saving it', async ({ page, sonar }) => {
        const paymentPage = new PaymentPage(page)
        await paymentPage.goto()
        await paymentPage.method.selectOption(PaymentPage.newCard)
        await expect(paymentPage.card.number).toBeVisible()
        // Only the card brands the processor takes are shown.
        await expect(paymentPage.acceptedCards).toHaveCount(2)

        await paymentPage.card.fill(NEW_CARD)
        await paymentPage.submit.click()

        await expect(page).toHaveURL(BillingPage.landingUrl)
        await expect(new BillingPage(page).success).toContainText('Payment successfully processed.')
        expect(await sonar.requestsTo('POST', `${ACCOUNT}/transactions/one_time_credit_card_payment`)).toMatchObject([
            {
                body: {
                    number: '4111111111111111',
                    expiration_month: '12',
                    expiration_year: '2099',
                    amount: '54.99',
                    name_on_account: 'Ada Example',
                    line1: '1 Example Street',
                    city: 'Milwaukee',
                    state: 'WI',
                    zip: '53202',
                    country: 'US',
                    cvc: '123',
                },
            },
        ])
        expect(await sonar.requestsTo('POST', `${ACCOUNT}/payment_methods`)).toHaveLength(0)
    })

    test('a customer pays with a new card and keeps it for auto pay', async ({ page, sonar }) => {
        const paymentPage = new PaymentPage(page)
        await paymentPage.goto()
        await paymentPage.method.selectOption(PaymentPage.newCard)
        await paymentPage.card.fill(NEW_CARD)
        await paymentPage.saveForAutoPay.click()
        await paymentPage.submit.click()

        await expect(new BillingPage(page).success).toContainText('Payment successfully processed.')
        // The card is saved first, then charged as a saved card (6003 is the id Sonar gave it).
        expect(await sonar.requestsTo('POST', `${ACCOUNT}/payment_methods`)).toMatchObject([
            { body: { type: 'credit card', account_number: '4111111111111111', auto: true } },
        ])
        expect(await sonar.requestsTo('POST', `${ACCOUNT}/transactions/payments`)).toMatchObject([
            { body: { payment_method_id: 6003, amount: '54.99' } },
        ])
        expect(await sonar.requestsTo('POST', `${ACCOUNT}/transactions/one_time_credit_card_payment`)).toHaveLength(0)
    })

    test('a declined payment keeps the customer on the payment page', async ({ page, sonar }) => {
        await sonar.respondWith('POST', `${ACCOUNT}/transactions/payments`, {
            success: false,
            response_message: 'Card declined.',
        })
        const paymentPage = new PaymentPage(page)
        await paymentPage.goto()
        await paymentPage.submit.click()

        await expect(paymentPage.errors).toContainText('Payment failed, please try another payment method.')
        await expect(page).toHaveURL(PaymentPage.path)
    })

    test('a declined new card shows the portal\'s own message', async ({ page, sonar }) => {
        await sonar.respondWith('POST', `${ACCOUNT}/transactions/one_time_credit_card_payment`, {
            success: false,
            response_message: 'Card declined.',
        })
        const paymentPage = new PaymentPage(page)
        await paymentPage.goto()
        await paymentPage.method.selectOption(PaymentPage.newCard)
        await paymentPage.card.fill(NEW_CARD)
        await paymentPage.submit.click()

        await expect(paymentPage.errors).toContainText('Payment failed. Please check your details and try again.')
        await expect(page).toHaveURL(PaymentPage.path)
    })

    test('a payment Sonar rejects outright keeps the customer on the payment page', async ({ page, sonar }) => {
        await sonar.failWith('POST', `${ACCOUNT}/transactions/payments`, 422, 'The amount is too large.')
        const paymentPage = new PaymentPage(page)
        await paymentPage.goto()
        await paymentPage.submit.click()

        await expect(paymentPage.errors).toContainText('Payment failed, please try another payment method.')
        await expect(page).toHaveURL(PaymentPage.path)
    })

    test('a new card with a number that cannot be real is not sent to Sonar', async ({ page, sonar }) => {
        const paymentPage = new PaymentPage(page)
        await paymentPage.goto()
        await paymentPage.method.selectOption(PaymentPage.newCard)
        await paymentPage.card.fill({ ...NEW_CARD, number: '4111 1111 1111 1112' })
        await paymentPage.submit.click()

        await expect(paymentPage.errors).toContainText('That credit card number is invalid.')
        expect(await sonar.requestsTo('POST', /\/transactions\//)).toHaveLength(0)
    })

    test('a customer with no payment method and no way to add a card is sent back', async ({
        page,
        sonar,
        settings,
    }) => {
        await settings.apply({ credit_card_payments_enabled: 0 })
        await sonar.respondWith('GET', `${ACCOUNT}/payment_methods`, [])
        const billingPage = new BillingPage(page)
        await billingPage.goto()
        await expect(billingPage.addCard).toHaveCount(0)

        await billingPage.makePayment.click()

        await expect(billingPage.errors).toContainText('payment method')
        await expect(page).toHaveURL(BillingPage.landingUrl)
    })

    test('the outstanding invoices can be shown on the payment page', async ({ page }) => {
        const paymentPage = new PaymentPage(page)
        await paymentPage.goto()
        const invoices = paymentPage.form.locator('.invoicesTable')
        await expect(invoices).toBeHidden()

        await paymentPage.form.locator('#toggleInvoices').click()

        await expect(invoices).toBeVisible()
        await expect(invoices.locator('tbody tr')).toHaveCount(1)
        await expect(invoices.locator('tbody tr')).toContainText('3001')
    })
})
