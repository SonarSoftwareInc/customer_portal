import { CUSTOMER } from '../../config/env'
import { BillingPage } from '../../pages/BillingPage'
import { LoginPage } from '../../pages/LoginPage'
import { Navigation } from '../../pages/Navigation'
import { expect, test } from '../../support/fixtures'

test.describe('login', () => {
    test('a guest is sent to the login page from a portal page', async ({ page }) => {
        await page.goto(BillingPage.path)

        await expect(page).toHaveURL('/')
        await expect(new LoginPage(page).username).toBeVisible()
    })

    test.fixme('a guest sent to the login page is told why', async ({ page }) => {
        // Known bug: PortalAuth redirects with ->withError(...), which flashes a
        // session value named "error" that no view reads; the views show what
        // ->withErrors(...) flashes (app/Http/Middleware/PortalAuth.php:17). The
        // "Your session has expired, please login again." message never appears.
        await page.goto(BillingPage.path)

        await expect(new LoginPage(page).errors).toContainText('Your session has expired, please login again.')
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

        await new Navigation(page).logOut.click()
        await expect(page).toHaveURL(LoginPage.path)
        await expect(loginPage.username).toBeVisible()

        // The session is over: portal pages ask for a login again.
        await page.goto(BillingPage.path)
        await expect(page).toHaveURL(LoginPage.path)
    })

    test('empty fields are pointed out without contacting Sonar', async ({ page, sonar }) => {
        const loginPage = new LoginPage(page)
        await loginPage.goto()
        await loginPage.submit.click()

        await expect(loginPage.fieldErrors).toHaveText([
            'The username field is required.',
            'The password field is required.',
        ])
        await expect(page).toHaveURL(LoginPage.path)
        expect(await sonar.requestsTo('POST', '/customer_portal/auth')).toHaveLength(0)

        // Filling a field in clears its message.
        await loginPage.username.fill(CUSTOMER.username)
        await loginPage.password.focus()
        await expect(loginPage.fieldErrors).toHaveText(['The password field is required.'])
    })

    test('the login page can be switched to another language', async ({ page }) => {
        const loginPage = new LoginPage(page)
        await loginPage.goto()
        await expect(loginPage.heading).toHaveText('Access your ISP account')
        await expect(loginPage.submit).toHaveText('Login')

        await loginPage.switchLanguage('fr')

        await expect(loginPage.heading).toHaveText('Accédez à votre compte ISP')
        await expect(loginPage.language).toHaveValue('fr')

        // The choice is remembered, and the other guest pages follow it.
        await loginPage.forgotLink.click()
        await expect(page.locator('html')).toHaveAttribute('lang', 'fr')
        await page.goto(LoginPage.path)
        await expect(loginPage.heading).toHaveText('Accédez à votre compte ISP')

        await loginPage.switchLanguage('en')
        await expect(loginPage.heading).toHaveText('Access your ISP account')
    })
})
