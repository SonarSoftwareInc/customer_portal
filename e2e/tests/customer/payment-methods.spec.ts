import { BillingPage } from '../../pages/BillingPage'
import { AddBankAccountPage, AddCardPage } from '../../pages/PaymentMethodPages'
import type { CardDetails } from '../../pages/PaymentPage'
import { expect, test } from '../../support/fixtures'

const ACCOUNT = '/accounts/1001'
const SAVED_CARD = { id: 6001, identifier: '4242' }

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

const savedCard = (overrides: Record<string, unknown> = {}) => ({
    id: SAVED_CARD.id,
    type: 'credit card',
    identifier: SAVED_CARD.identifier,
    expiration_month: 12,
    expiration_year: 2099,
    auto: false,
    name_on_account: 'Ada Example',
    ...overrides,
})

const BANK_ACCOUNT = { id: 6002, type: 'echeck', identifier: '6789', auto: false, name_on_account: 'Ada Example' }

test.describe('credit cards', () => {
    test('a customer adds a credit card', async ({ page, sonar }) => {
        const billingPage = new BillingPage(page)
        await billingPage.goto()
        await billingPage.addCard.click()
        await expect(page).toHaveURL(AddCardPage.path)

        const addCardPage = new AddCardPage(page)
        await addCardPage.card.fill(NEW_CARD)
        await addCardPage.submit.click()

        await expect(page).toHaveURL(BillingPage.landingUrl)
        await expect(billingPage.success).toContainText('Card added successfully.')
        expect(await sonar.requestsTo('POST', `${ACCOUNT}/payment_methods`)).toMatchObject([
            {
                body: {
                    type: 'credit card',
                    account_number: '4111111111111111',
                    expiration_month: '12',
                    expiration_year: '2099',
                    name_on_account: 'Ada Example',
                    line1: '1 Example Street',
                    city: 'Milwaukee',
                    state: 'WI',
                    zip: '53202',
                    country: 'US',
                    cvc: '123',
                    auto: false,
                },
            },
        ])
    })

    test('a card can be saved for auto pay as it is added', async ({ page, sonar }) => {
        const addCardPage = new AddCardPage(page)
        await addCardPage.goto()
        await addCardPage.card.fill(NEW_CARD)
        await addCardPage.autoPay.click()
        await addCardPage.submit.click()

        await expect(new BillingPage(page).success).toContainText('Card added successfully.')
        expect(await sonar.requestsTo('POST', `${ACCOUNT}/payment_methods`)).toMatchObject([{ body: { auto: true } }])
    })

    test('a card number that cannot be real is refused before it reaches Sonar', async ({ page, sonar }) => {
        const addCardPage = new AddCardPage(page)
        await addCardPage.goto()
        await addCardPage.card.fill({ ...NEW_CARD, number: '4111 1111 1111 1112' })
        await addCardPage.submit.click()

        await expect(addCardPage.errors).toContainText('That credit card number is invalid.')
        await expect(page).toHaveURL(AddCardPage.path)
        // What was typed is kept, except the card number and security code.
        await expect(addCardPage.card.name).toHaveValue(NEW_CARD.name)
        expect(await sonar.requestsTo('POST', `${ACCOUNT}/payment_methods`)).toHaveLength(0)
    })

    test('a card Sonar refuses is reported', async ({ page, sonar }) => {
        await sonar.failWith('POST', `${ACCOUNT}/payment_methods`, 422, 'The card was declined.')
        const addCardPage = new AddCardPage(page)
        await addCardPage.goto()
        await addCardPage.card.fill(NEW_CARD)
        await addCardPage.submit.click()

        await expect(addCardPage.errors).toBeVisible()
        await expect(page).toHaveURL(AddCardPage.path)
    })

    test('a card that has already expired is refused before it reaches Sonar', async ({ page, sonar }) => {
        const addCardPage = new AddCardPage(page)
        await addCardPage.goto()
        await addCardPage.card.fill({ ...NEW_CARD, expiration: '01 / 2020' })
        await addCardPage.submit.click()

        await expect(addCardPage.errors).toBeVisible()
        await expect(page).toHaveURL(AddCardPage.path)
        expect(await sonar.requestsTo('POST', `${ACCOUNT}/payment_methods`)).toHaveLength(0)
    })

    test('an expired card is refused with the portal\'s own message', async ({ page, sonar }) => {
        const addCardPage = new AddCardPage(page)
        await addCardPage.goto()
        await addCardPage.card.fill({ ...NEW_CARD, expiration: '01 / 2020' })
        await addCardPage.submit.click()

        await expect(addCardPage.errors).toContainText('That credit card has expired.')
        await expect(page).toHaveURL(AddCardPage.path)
        expect(await sonar.requestsTo('POST', `${ACCOUNT}/payment_methods`)).toHaveLength(0)
    })

    test('a customer deletes a saved card', async ({ page, sonar }) => {
        const billingPage = new BillingPage(page)
        await billingPage.goto()

        await billingPage.paymentMethod(SAVED_CARD.identifier).delete.click()

        await expect(billingPage.success).toContainText('Payment method deleted successfully.')
        await expect(page).toHaveURL(BillingPage.landingUrl)
        expect(await sonar.requestsTo('DELETE', `${ACCOUNT}/payment_methods/${SAVED_CARD.id}`)).toHaveLength(1)

        // Once Sonar no longer lists the card, neither does the portal.
        await sonar.respondWith('GET', `${ACCOUNT}/payment_methods`, [])
        await billingPage.goto()
        await expect(billingPage.paymentMethod(SAVED_CARD.identifier).row).toHaveCount(0)
    })

    test('a customer turns auto pay on for a saved card', async ({ page, sonar }) => {
        const billingPage = new BillingPage(page)
        await billingPage.goto()
        const card = billingPage.paymentMethod(SAVED_CARD.identifier)
        await expect(card.autoPayBadge).toHaveCount(0)

        await card.toggleAutoPay.click()

        await expect(billingPage.success).toContainText('Auto pay successfully enabled.')
        expect(await sonar.requestsTo('PATCH', `${ACCOUNT}/payment_methods/${SAVED_CARD.id}/toggle_auto`)).toMatchObject([
            { body: { auto: true } },
        ])
    })

    test('a customer turns auto pay off for a card that has it', async ({ page, sonar }) => {
        await sonar.respondWith('GET', `${ACCOUNT}/payment_methods`, [savedCard({ auto: true })])
        const billingPage = new BillingPage(page)
        await billingPage.goto()
        const card = billingPage.paymentMethod(SAVED_CARD.identifier)
        await expect(card.autoPayBadge).toBeVisible()

        await card.toggleAutoPay.click()

        await expect(billingPage.success).toContainText('Auto pay successfully disabled.')
        expect(await sonar.requestsTo('PATCH', `${ACCOUNT}/payment_methods/${SAVED_CARD.id}/toggle_auto`)).toMatchObject([
            { body: { auto: false } },
        ])
    })

    test('an expired card is not offered at all', async ({ page, sonar }) => {
        await sonar.respondWith('GET', `${ACCOUNT}/payment_methods`, [
            savedCard(),
            savedCard({ id: 6009, identifier: '0005', expiration_month: 1, expiration_year: 2020 }),
        ])
        const billingPage = new BillingPage(page)
        await billingPage.goto()

        await expect(billingPage.paymentMethod(SAVED_CARD.identifier).row).toBeVisible()
        await expect(billingPage.paymentMethod('0005').row).toHaveCount(0)
    })
})

test.describe('bank accounts', () => {
    test('bank accounts are not offered unless the portal is set up for them', async ({ page }) => {
        const billingPage = new BillingPage(page)
        await billingPage.goto()

        await expect(billingPage.addCard).toBeVisible()
        await expect(billingPage.addBankAccount).toHaveCount(0)
    })

    test('a customer adds a bank account', async ({ page, sonar, settings }) => {
        await settings.apply({ bank_payments_enabled: 1 })
        const billingPage = new BillingPage(page)
        await billingPage.goto()
        await billingPage.addBankAccount.click()
        await expect(page).toHaveURL(AddBankAccountPage.path)

        const addBankAccountPage = new AddBankAccountPage(page)
        await addBankAccountPage.name.fill('Ada Example')
        await addBankAccountPage.accountNumber.fill('000123456789')
        await addBankAccountPage.routingNumber.fill('110000000')
        await addBankAccountPage.accountType.selectOption('savings')
        await addBankAccountPage.line1.fill('1 Example Street')
        await addBankAccountPage.city.fill('Milwaukee')
        await addBankAccountPage.state.selectOption('WI')
        await addBankAccountPage.zip.fill('53202')
        await addBankAccountPage.submit.click()

        await expect(page).toHaveURL(BillingPage.landingUrl)
        await expect(billingPage.success).toContainText('Bank account added successfully.')
        expect(await sonar.requestsTo('POST', `${ACCOUNT}/payment_methods`)).toMatchObject([
            {
                body: {
                    type: 'bank account',
                    account_number: '000123456789',
                    routing_number: '110000000',
                    name_on_account: 'Ada Example',
                    account_type: 'savings',
                    auto: false,
                    line1: '1 Example Street',
                    city: 'Milwaukee',
                    state: 'WI',
                    zip: '53202',
                    country: 'US',
                },
            },
        ])
    })

    test('a Canadian bank account is added by institution and transit number', async ({ page, sonar, settings }) => {
        await settings.apply({ bank_payments_enabled: 1 })
        const addBankAccountPage = new AddBankAccountPage(page)
        await addBankAccountPage.goto()
        await expect(addBankAccountPage.routingNumber).toBeVisible()
        await expect(addBankAccountPage.institutionNumber).toBeHidden()

        await addBankAccountPage.selectCountry('CA')
        await expect(addBankAccountPage.routingNumber).toBeHidden()

        await addBankAccountPage.name.fill('Ada Example')
        await addBankAccountPage.accountNumber.fill('1234567')
        await addBankAccountPage.institutionNumber.fill('003')
        await addBankAccountPage.transitNumber.fill('12345')
        await addBankAccountPage.line1.fill('1 Example Street')
        await addBankAccountPage.city.fill('Edmonton')
        await addBankAccountPage.state.selectOption('AB')
        await addBankAccountPage.zip.fill('T5J 0N3')
        await addBankAccountPage.submit.click()

        await expect(new BillingPage(page).success).toContainText('Bank account added successfully.')
        expect(await sonar.requestsTo('POST', `${ACCOUNT}/payment_methods`)).toMatchObject([
            { body: { type: 'bank account', routing_number: '000312345', country: 'CA', state: 'AB' } },
        ])
    })

    test('a state or province with an apostrophe in its name can be chosen', async ({ page, settings }) => {
        await settings.apply({ bank_payments_enabled: 1 })
        const addBankAccountPage = new AddBankAccountPage(page)
        await addBankAccountPage.goto()

        await addBankAccountPage.selectCountry('BD')

        // The value used to be cut off at the apostrophe ("Cox").
        await addBankAccountPage.state.selectOption({ label: "Cox's Bazar" })
        await expect(addBankAccountPage.state).toHaveValue("Cox's Bazar")
    })

    test('a saved bank account is listed and can be deleted', async ({ page, sonar, settings }) => {
        await settings.apply({ bank_payments_enabled: 1 })
        await sonar.respondWith('GET', `${ACCOUNT}/payment_methods`, [savedCard(), BANK_ACCOUNT])
        const billingPage = new BillingPage(page)
        await billingPage.goto()
        const bankAccount = billingPage.paymentMethod(`\\*{4}${BANK_ACCOUNT.identifier}`)
        await expect(bankAccount.row).toBeVisible()

        await bankAccount.delete.click()

        await expect(billingPage.success).toContainText('Payment method deleted successfully.')
        expect(await sonar.requestsTo('DELETE', `${ACCOUNT}/payment_methods/${BANK_ACCOUNT.id}`)).toHaveLength(1)
    })

    test('a bank account is refused while bank payments are off', async ({ page, sonar }) => {
        // The form itself is still reachable by its address when the setting is off.
        const addBankAccountPage = new AddBankAccountPage(page)
        await addBankAccountPage.goto()
        await addBankAccountPage.name.fill('Ada Example')
        await addBankAccountPage.accountNumber.fill('000123456789')
        await addBankAccountPage.routingNumber.fill('110000000')
        await addBankAccountPage.line1.fill('1 Example Street')
        await addBankAccountPage.city.fill('Milwaukee')
        await addBankAccountPage.zip.fill('53202')
        await addBankAccountPage.submit.click()

        await expect(addBankAccountPage.errors).toBeVisible()
        await expect(page).toHaveURL(AddBankAccountPage.path)
        expect(await sonar.requestsTo('POST', `${ACCOUNT}/payment_methods`)).toHaveLength(0)
    })
})
