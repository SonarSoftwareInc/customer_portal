import { CUSTOMER } from '../../config/env'
import { BillingPage } from '../../pages/BillingPage'
import { LoginPage } from '../../pages/LoginPage'
import { expect, test } from '../../support/fixtures'

test.describe('login', () => {
    test('a guest is sent to the login page from a portal page', async ({ page }) => {
        await page.goto(BillingPage.path)

        await expect(page).toHaveURL('/')
        await expect(new LoginPage(page).username).toBeVisible()
    })

    test('valid credentials open the billing page', async ({ page, sonar }) => {
        const loginPage = new LoginPage(page)
        await loginPage.goto()
        await loginPage.login(CUSTOMER.username, CUSTOMER.password)

        await expect(page).toHaveURL(BillingPage.landingUrl)

        const authRequests = (await sonar.requests()).filter((r) => r.path === '/customer_portal/auth')
        expect(authRequests).toHaveLength(1)
        expect(authRequests[0].body).toEqual({ username: CUSTOMER.username, password: CUSTOMER.password })
    })

    test('invalid credentials are rejected with an error', async ({ page }) => {
        const loginPage = new LoginPage(page)
        await loginPage.goto()
        await loginPage.login(CUSTOMER.username, 'not-the-password')

        await expect(page).toHaveURL('/')
        await expect(loginPage.errors).toBeVisible()
        await expect(loginPage.username).toBeVisible()
    })

    test('logging out ends the session', async ({ page }) => {
        const loginPage = new LoginPage(page)
        await loginPage.goto()
        await loginPage.login(CUSTOMER.username, CUSTOMER.password)
        await expect(page).toHaveURL(BillingPage.landingUrl)

        await page.goto('/logout')
        await page.goto(BillingPage.path)

        await expect(page).toHaveURL('/')
    })
})
