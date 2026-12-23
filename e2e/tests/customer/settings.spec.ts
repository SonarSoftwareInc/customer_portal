import { BillingPage } from '../../pages/BillingPage'
import { LoginPage } from '../../pages/LoginPage'
import { Navigation } from '../../pages/Navigation'
import { SettingsPage } from '../../pages/SettingsPage'
import { logInCustomer } from '../../support/customer'
import { blockInternet, expect, test } from '../../support/fixtures'
import { BASELINE_SETTINGS, settingsKey } from '../../support/settings'

/*
 * The administrator is not a customer: /settings is opened in a browser with no
 * portal session, and unlocked with the settings key instead. The customer's
 * side of a change is checked in a second browser context that is logged in.
 */
test.use({ storageState: { cookies: [], origins: [] } })

test.describe('settings', () => {
    test('the settings page is locked until the settings key is entered', async ({ page }) => {
        const settingsPage = new SettingsPage(page)
        await settingsPage.goto()

        await expect(settingsPage.key).toBeVisible()
        await expect(settingsPage.form).toHaveCount(0)
    })

    test('a wrong settings key is rejected', async ({ page }) => {
        const settingsPage = new SettingsPage(page)
        await settingsPage.goto()
        await settingsPage.unlock('this-is-not-the-settings-key')

        await expect(settingsPage.errors).toContainText('Invalid settings key.')
        await expect(settingsPage.form).toHaveCount(0)
        await expect(settingsPage.key).toBeVisible()
    })

    test('settings cannot be saved without unlocking the page', async ({ page }) => {
        // A locked page has no settings form, so post what the form would.
        await new SettingsPage(page).goto()
        const token = await page.locator('#authForm input[name="_token"]').inputValue()

        const response = await page.request.post(SettingsPage.path, {
            form: { ...BASELINE_SETTINGS, isp_name: 'Not The Administrator', _token: token },
            maxRedirects: 0,
        })

        expect(response.status()).toBe(401)
        await page.goto(LoginPage.path)
        await expect(new LoginPage(page).heading).toHaveText('Access your ISP account')
    })

    test('the settings key unlocks the page, which shows the current settings', async ({ page, sonar }) => {
        const settingsPage = new SettingsPage(page)
        await settingsPage.goto()
        await settingsPage.unlock(settingsKey())

        await expect(page).toHaveURL(SettingsPage.path)
        await expect(settingsPage.form).toBeVisible()
        await expect(settingsPage.field('isp_name')).toHaveValue('ISP')
        await expect(settingsPage.field('ticketing_enabled')).not.toBeChecked()
        await expect(settingsPage.field('credit_card_payments_enabled')).toBeChecked()
        // The choices for tickets opened from the portal come from Sonar.
        await expect(settingsPage.field('inbound_email_account_id').locator('option')).toHaveText(['Support inbox'])
        await expect(settingsPage.field('ticket_group_id').locator('option')).toHaveText(['Customer support'])
        expect(await sonar.requestsTo('GET', '/system/tickets/ticket_groups')).not.toHaveLength(0)
    })

    test('a changed company name and a switched-on section reach the customer', async ({
        page,
        browser,
        settings,
    }) => {
        // Nothing is changed by this call; it makes the fixture put the baseline back afterwards.
        await settings.apply({})

        const settingsPage = new SettingsPage(page)
        await settingsPage.goto()
        await settingsPage.unlock(settingsKey())
        await settingsPage.field('isp_name').fill('Coastal Fibre')
        await settingsPage.setToggle('ticketing_enabled', true)
        await settingsPage.save.click()

        // The page comes back with what was saved.
        await expect(page).toHaveURL(SettingsPage.path)
        await expect(settingsPage.errors).toHaveCount(0)
        await expect(settingsPage.field('isp_name')).toHaveValue('Coastal Fibre')
        await expect(settingsPage.field('ticketing_enabled')).toBeChecked()

        // A guest sees the new name on the login page...
        const guest = await browser.newContext()
        await blockInternet(guest)
        const guestPage = await guest.newPage()
        await guestPage.goto(LoginPage.path)
        await expect(new LoginPage(guestPage).heading).toHaveText('Access your Coastal Fibre account')
        await expect(guestPage).toHaveTitle('Coastal Fibre')
        await guest.close()

        // ...and a customer finds tickets in the sidebar.
        const customer = await browser.newContext({ storageState: await logInCustomer() })
        await blockInternet(customer)
        const customerPage = await customer.newPage()
        await new BillingPage(customerPage).goto()
        const navigation = new Navigation(customerPage)
        await expect(navigation.tickets).toBeVisible()
        await navigation.tickets.click()
        await expect(customerPage).toHaveURL('/portal/tickets')
        await customer.close()

        // Switching it off again takes tickets away.
        await settingsPage.setToggle('ticketing_enabled', false)
        await settingsPage.field('isp_name').fill('ISP')
        await settingsPage.save.click()
        await expect(settingsPage.field('ticketing_enabled')).not.toBeChecked()
    })

    test('a message for the login page is shown to guests', async ({ page, browser, settings }) => {
        await settings.apply({})

        const settingsPage = new SettingsPage(page)
        await settingsPage.goto()
        await settingsPage.unlock(settingsKey())
        // The message is written in a rich text editor, which lives in a frame of its own.
        const editor = page.frameLocator('#login_page_message_ifr').locator('body')
        await editor.fill('Planned maintenance this Sunday from 2am to 4am.')
        await settingsPage.save.click()
        await expect(page).toHaveURL(SettingsPage.path)
        await expect(settingsPage.errors).toHaveCount(0)

        const guest = await browser.newContext()
        await blockInternet(guest)
        const guestPage = await guest.newPage()
        await guestPage.goto(LoginPage.path)
        await expect(guestPage.locator('#main')).toContainText('Planned maintenance this Sunday from 2am to 4am.')
        await guest.close()
    })

    test('a save with a required setting left empty is rejected and nothing changes', async ({ page, settings }) => {
        await settings.apply({})

        const settingsPage = new SettingsPage(page)
        await settingsPage.goto()
        await settingsPage.unlock(settingsKey())
        await settingsPage.field('isp_name').fill('')
        await settingsPage.field('decimal_separator').fill(';')
        await settingsPage.save.click()

        await expect(settingsPage.errors).toContainText('isp name field is required')

        await page.goto(SettingsPage.path)
        await expect(settingsPage.field('isp_name')).toHaveValue('ISP')
        await expect(settingsPage.field('decimal_separator')).toHaveValue('.')
    })
})
