import { BillingPage } from '../../pages/BillingPage'
import { ContractsPage } from '../../pages/ContractsPage'
import { DataUsagePage } from '../../pages/DataUsagePage'
import { Navigation } from '../../pages/Navigation'
import { ProfilePage } from '../../pages/ProfilePage'
import { TicketsPage } from '../../pages/TicketPages'
import { expect, test } from '../../support/fixtures'

test.describe('navigation', () => {
    test('a new portal offers billing and the profile only', async ({ page }) => {
        await new BillingPage(page).goto()
        const navigation = new Navigation(page)

        await expect(navigation.billing).toBeVisible()
        await expect(navigation.profile).toBeVisible()
        await expect(navigation.logOut).toBeVisible()
        await expect(navigation.tickets).toHaveCount(0)
        await expect(navigation.dataUsage).toHaveCount(0)
        await expect(navigation.contracts).toHaveCount(0)
    })

    test('the sidebar leads to every section that is switched on', async ({ page, settings }) => {
        await settings.apply({ ticketing_enabled: 1, data_usage_enabled: 1, contracts_enabled: 1 })
        await new BillingPage(page).goto()
        const navigation = new Navigation(page)
        await expect(navigation.selected).toHaveAttribute('href', /\/portal\/billing/)

        await navigation.tickets.click()
        await expect(page).toHaveURL(TicketsPage.path)
        await expect(navigation.selected).toHaveAttribute('href', /\/portal\/tickets$/)

        await navigation.dataUsage.click()
        await expect(page).toHaveURL(DataUsagePage.path)
        await expect(navigation.selected).toHaveAttribute('href', /\/portal\/data_usage$/)

        await navigation.contracts.click()
        await expect(page).toHaveURL(ContractsPage.path)
        await expect(navigation.selected).toHaveAttribute('href', /\/portal\/agreements$/)

        await navigation.profile.click()
        await expect(page).toHaveURL(ProfilePage.path)
        await expect(navigation.selected).toHaveAttribute('href', /\/portal\/profile$/)

        await navigation.billing.click()
        await expect(page).toHaveURL(BillingPage.landingUrl)
    })

    for (const section of [
        { name: 'tickets', path: TicketsPage.path },
        { name: 'data usage', path: DataUsagePage.path },
        { name: 'agreements', path: ContractsPage.path },
    ]) {
        test(`${section.name} cannot be opened by address while switched off`, async ({ page }) => {
            const billingPage = new BillingPage(page)
            await billingPage.goto()

            await page.goto(section.path)

            await expect(billingPage.errors).toContainText('That section is disabled.')
            await expect(page).not.toHaveURL(section.path)
        })
    }
})
