import { CUSTOMER } from '../../config/env'
import { BillingPage } from '../../pages/BillingPage'
import { LoginPage } from '../../pages/LoginPage'
import { Navigation } from '../../pages/Navigation'
import { ProfilePage } from '../../pages/ProfilePage'
import { expect, test } from '../../support/fixtures'

const CONTACT = '/accounts/1001/contacts/2001'
const NEW_PASSWORD = 'marble-Lantern-27-quiet'

test.describe('profile', () => {
    test('shows the contact details Sonar holds', async ({ page }) => {
        const profilePage = new ProfilePage(page)
        await profilePage.goto()

        await expect(profilePage.name).toHaveValue('Ada Example')
        await expect(profilePage.email).toHaveValue('ada@example.com')
        await expect(profilePage.mobilePhone).toHaveValue('(555) 555-0100')
        await expect(profilePage.homePhone).toHaveValue('')
    })

    test('a customer updates their name, email address and phone numbers', async ({ page, sonar }) => {
        const profilePage = new ProfilePage(page)
        await profilePage.goto()
        await profilePage.name.fill('Ada B. Example')
        await profilePage.email.fill('ada.b@example.com')
        await profilePage.emailCurrentPassword.fill(CUSTOMER.password)
        await profilePage.homePhone.fill('5555550111')
        await profilePage.saveDetails.click()

        await expect(profilePage.success).toContainText('Profile updated.')
        await expect(page).toHaveURL(ProfilePage.path)
        expect(await sonar.requestsTo('PATCH', CONTACT)).toMatchObject([
            {
                body: {
                    name: 'Ada B. Example',
                    email_address: 'ada.b@example.com',
                    phone_numbers: {
                        home: { number: '5555550111' },
                        mobile: { number: '5555550100' },
                    },
                },
            },
        ])
    })

    test('an invalid email address is pointed out without contacting Sonar', async ({ page, sonar }) => {
        const profilePage = new ProfilePage(page)
        await profilePage.goto()
        await profilePage.email.fill('not-an-email-address')
        await profilePage.saveDetails.click()

        await expect(profilePage.fieldErrors).toContainText('must be a valid email address')
        expect(await sonar.requestsTo('PATCH', CONTACT)).toHaveLength(0)
    })

    test('a profile Sonar will not save is reported and what was typed is kept', async ({ page, sonar }) => {
        await sonar.failWith('PATCH', CONTACT, 422, 'The email address is already in use.')
        const profilePage = new ProfilePage(page)
        await profilePage.goto()
        await profilePage.name.fill('Ada B. Example')
        await profilePage.saveDetails.click()

        await expect(profilePage.errors).toBeVisible()
        await expect(profilePage.name).toHaveValue('Ada B. Example')
    })

    test('a customer changes their password', async ({ page, sonar }) => {
        const profilePage = new ProfilePage(page)
        await profilePage.goto()
        await profilePage.updatePassword(CUSTOMER.password, NEW_PASSWORD)

        // Every browser has to log in with the new password, this one included.
        const loginPage = new LoginPage(page)
        await expect(page).toHaveURL(LoginPage.path)
        await expect(loginPage.success).toContainText('Password has been reset. Please login again.')
        // The current password is checked with Sonar before the new one is saved.
        expect(await sonar.requestsTo('POST', '/customer_portal/auth')).toMatchObject([
            { body: { username: CUSTOMER.username, password: CUSTOMER.password } },
        ])
        expect(await sonar.requestsTo('PATCH', CONTACT)).toMatchObject([{ body: { password: NEW_PASSWORD } }])
    })

    test('the password is not changed when the current password is wrong', async ({ page, sonar }) => {
        const profilePage = new ProfilePage(page)
        await profilePage.goto()
        await profilePage.updatePassword('not-my-password', NEW_PASSWORD)

        await expect(profilePage.errors).toContainText('Current password is incorrect.')
        expect(await sonar.requestsTo('PATCH', CONTACT)).toHaveLength(0)
    })

    test('a new password that is too easy to guess is refused when the portal asks for strong ones', async ({
        page,
        sonar,
        settings,
    }) => {
        await settings.apply({ password_strength_required: 5 })
        const profilePage = new ProfilePage(page)
        await profilePage.goto()
        await profilePage.updatePassword(CUSTOMER.password, 'password1')

        await expect(profilePage.errors).toContainText('Password is generally too weak')
        expect(await sonar.requestsTo('PATCH', CONTACT)).toHaveLength(0)
    })

    test('a password confirmation that does not match is pointed out', async ({ page, sonar }) => {
        const profilePage = new ProfilePage(page)
        await profilePage.goto()
        await profilePage.updatePassword(CUSTOMER.password, NEW_PASSWORD, 'something-else-entirely')

        await expect(profilePage.fieldErrors).toContainText('confirmation does not match')
        expect(await sonar.requests()).not.toContainEqual(expect.objectContaining({ method: 'PATCH' }))
    })

    test('the portal follows the language the customer chooses', async ({ page }) => {
        const profilePage = new ProfilePage(page)
        const navigation = new Navigation(page)
        await profilePage.goto()
        await expect(navigation.billing).toContainText('Billing')

        try {
            await profilePage.switchLanguage('fr')
            await expect(navigation.billing).toContainText('Facturation')

            // The choice is stored with the customer's username, so it holds on other pages.
            await new BillingPage(page).goto()
            await expect(navigation.billing).toContainText('Facturation')
        } finally {
            // It is stored in the portal's database, which later tests share.
            await profilePage.goto()
            await profilePage.switchLanguage('en')
        }
        await expect(navigation.billing).toContainText('Billing')
    })
})
