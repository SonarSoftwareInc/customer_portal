import { CUSTOMER } from '../config/env'
import { LoginPage } from '../pages/LoginPage'
import { BillingPage } from '../pages/BillingPage'
import { AUTH_STATE } from '../playwright.config'
import { expect, test as setup } from '../support/fixtures'

/** Logs in once and saves the session for every test in the "customer" project. */
setup('log in as the customer', async ({ page }) => {
    const loginPage = new LoginPage(page)
    await loginPage.goto()
    await loginPage.login(CUSTOMER.username, CUSTOMER.password)
    await expect(page).toHaveURL(BillingPage.landingUrl)

    await page.context().storageState({ path: AUTH_STATE })
})
