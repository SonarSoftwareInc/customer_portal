import { CUSTOMER } from '../../config/env'
import { LoginPage } from '../../pages/LoginPage'
import { NewPasswordPage, PasswordResetPage } from '../../pages/PasswordResetPage'
import { expect, test } from '../../support/fixtures'
import { Mailbox } from '../../support/mail'

/** The customer who already has a login. See stub/fixtures.mjs. */
const CUSTOMER_EMAIL = 'ada@example.com'
const CUSTOMER_CONTACT = '/accounts/1001/contacts/2001'
const NEW_PASSWORD = 'marble-Lantern-27-quiet'

test.describe('forgotten password', () => {
    test('a customer resets their password with the link emailed to them', async ({ page, sonar }) => {
        const mailbox = new Mailbox()
        const loginPage = new LoginPage(page)

        await loginPage.goto()
        await loginPage.forgotLink.click()
        await expect(page).toHaveURL(PasswordResetPage.path)

        await new PasswordResetPage(page).requestLink(CUSTOMER_EMAIL)

        await expect(page).toHaveURL(LoginPage.path)
        await expect(loginPage.success).toContainText('instructions on how to reset your password')
        expect(await sonar.requestsTo('POST', '/customer_portal/email_lookup')).toMatchObject([
            { body: { email_address: CUSTOMER_EMAIL, check_if_available: false } },
        ])

        const link = await mailbox.linkPath('reset')
        expect(mailbox.recipient()).toBe(CUSTOMER_EMAIL)
        // The email reminds the customer of their username.
        expect(mailbox.text()).toContain(CUSTOMER.username)

        await page.goto(link)
        await new NewPasswordPage(page).reset(CUSTOMER_EMAIL, NEW_PASSWORD)

        await expect(page).toHaveURL(LoginPage.path)
        await expect(loginPage.success).toContainText('Password has been reset')
        expect(await sonar.requestsTo('PATCH', CUSTOMER_CONTACT)).toMatchObject([{ body: { password: NEW_PASSWORD } }])

        // The link works once.
        await page.goto(link)
        await expect(page).toHaveURL(LoginPage.path)
        await expect(loginPage.errors).toContainText('Password reset token is not valid')
    })

    test('an email address without a login gets no link', async ({ page }) => {
        const passwordResetPage = new PasswordResetPage(page)
        await passwordResetPage.goto()
        await passwordResetPage.requestLink('nobody@example.com')

        await expect(page).toHaveURL(PasswordResetPage.path)
        await expect(passwordResetPage.errors).toContainText('does not have an account associated with it')
    })

    test('the password is not changed when the email address is not the one the link was sent to', async ({
        page,
        sonar,
    }) => {
        const mailbox = new Mailbox()
        const passwordResetPage = new PasswordResetPage(page)
        await passwordResetPage.goto()
        await passwordResetPage.requestLink(CUSTOMER_EMAIL)
        const link = await mailbox.linkPath('reset')

        await page.goto(link)
        const newPasswordPage = new NewPasswordPage(page)
        await newPasswordPage.reset('someone.else@example.com', NEW_PASSWORD)

        await expect(page).toHaveURL(link)
        await expect(newPasswordPage.errors).toContainText('Email address does not match')
        expect(await sonar.requestsTo('PATCH', CUSTOMER_CONTACT)).toHaveLength(0)
    })

    test('a reset link that was never issued leads back to the login page', async ({ page }) => {
        await page.goto('/reset/thisTokenWasNeverIssuedToAnybody')

        await expect(page).toHaveURL(LoginPage.path)
        await expect(new LoginPage(page).errors).toContainText('Password reset token is not valid')
    })
})
