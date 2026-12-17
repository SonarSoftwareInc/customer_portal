import { CreateAccountPage, RegistrationPage } from '../../pages/RegistrationPage'
import { LoginPage } from '../../pages/LoginPage'
import { expect, test } from '../../support/fixtures'
import { Mailbox, receivesMail } from '../../support/mail'

/** A contact Sonar knows by email address who has no portal login yet. See stub/fixtures.mjs. */
const REGISTRANT = { email: 'e2e-registrant@sonar.software', accountId: 1001, contactId: 2002 }
const STRONG_PASSWORD = 'plum-Kettle-49-drift'

test.describe('registration', () => {
    /*
     * Before it asks Sonar about an email address, the portal checks that the
     * address's domain receives mail, with a real DNS lookup. These tests
     * therefore need DNS; without it they are skipped rather than failed.
     */
    test.beforeAll(async () => {
        const domain = REGISTRANT.email.split('@')[1]
        test.skip(!(await receivesMail(domain)), `No MX records found for ${domain}: is DNS reachable?`)
    })

    test('a contact registers with the link emailed to them', async ({ page, sonar }) => {
        const mailbox = new Mailbox()
        const loginPage = new LoginPage(page)

        await loginPage.goto()
        await loginPage.registerLink.click()
        await expect(page).toHaveURL(RegistrationPage.path)

        await new RegistrationPage(page).requestLink(REGISTRANT.email)

        await expect(page).toHaveURL(LoginPage.path)
        await expect(loginPage.success).toContainText('You will receive an email shortly')
        expect(await sonar.requestsTo('POST', '/customer_portal/email_lookup')).toMatchObject([
            { body: { email_address: REGISTRANT.email, check_if_available: true } },
        ])

        const link = await mailbox.linkPath('create')
        expect(mailbox.recipient()).toBe(REGISTRANT.email)

        await page.goto(link)
        const createAccountPage = new CreateAccountPage(page)
        await expect(createAccountPage.form).toBeVisible()
        await createAccountPage.create({
            email: REGISTRANT.email,
            username: 'grace.example',
            password: STRONG_PASSWORD,
        })

        await expect(page).toHaveURL(LoginPage.path)
        await expect(loginPage.success).toContainText('Account created')
        expect(
            await sonar.requestsTo('PATCH', `/accounts/${REGISTRANT.accountId}/contacts/${REGISTRANT.contactId}`),
        ).toMatchObject([{ body: { username: 'grace.example', password: STRONG_PASSWORD } }])

        // The link works once.
        await page.goto(link)
        await expect(page).toHaveURL(RegistrationPage.path)
        await expect(new RegistrationPage(page).errors).toContainText('that token is not valid')
    })

    test('an email address Sonar does not know gets no link', async ({ page }) => {
        const registrationPage = new RegistrationPage(page)
        await registrationPage.goto()
        await registrationPage.requestLink('e2e-nobody@sonar.software')

        await expect(page).toHaveURL(RegistrationPage.path)
        await expect(registrationPage.errors).toContainText('either not found, or already has an account')
    })

    test('the account is not created when the email address is not the one the link was sent to', async ({
        page,
        sonar,
    }) => {
        const mailbox = new Mailbox()
        const registrationPage = new RegistrationPage(page)
        await registrationPage.goto()
        await registrationPage.requestLink(REGISTRANT.email)
        const link = await mailbox.linkPath('create')

        await page.goto(link)
        const createAccountPage = new CreateAccountPage(page)
        await createAccountPage.create({
            email: 'someone.else@example.com',
            username: 'grace.example',
            password: STRONG_PASSWORD,
        })

        await expect(page).toHaveURL(link)
        await expect(createAccountPage.errors).toContainText('Email address does not match')
        expect(await sonar.requestsTo('PATCH', /\/contacts\//)).toHaveLength(0)
    })

    test('the creation form points out a password confirmation that does not match', async ({ page, sonar }) => {
        const mailbox = new Mailbox()
        const registrationPage = new RegistrationPage(page)
        await registrationPage.goto()
        await registrationPage.requestLink(REGISTRANT.email)
        await page.goto(await mailbox.linkPath('create'))

        const createAccountPage = new CreateAccountPage(page)
        await createAccountPage.email.fill(REGISTRANT.email)
        await createAccountPage.username.fill('grace.example')
        await createAccountPage.password.fill(STRONG_PASSWORD)
        await createAccountPage.passwordConfirmation.fill('something-else-entirely')
        await createAccountPage.submit.click()

        await expect(createAccountPage.fieldErrors).toContainText('confirmation does not match')
        expect(await sonar.requestsTo('PATCH', /\/contacts\//)).toHaveLength(0)
    })

})

test.describe('registration without a usable link or address', () => {
    test('a link that was never issued leads back to the registration form', async ({ page }) => {
        await page.goto('/create/thisTokenWasNeverIssuedToAnybody')

        await expect(page).toHaveURL(RegistrationPage.path)
        await expect(new RegistrationPage(page).errors).toContainText('that token is not valid')
    })

    test('an address at a domain that cannot receive mail is turned down before Sonar is asked', async ({
        page,
        sonar,
    }) => {
        const registrationPage = new RegistrationPage(page)
        await registrationPage.goto()
        // example.com publishes that it accepts no mail.
        await registrationPage.requestLink('someone@example.com')

        await expect(page).toHaveURL(RegistrationPage.path)
        await expect(registrationPage.errors).toContainText('must be a valid email address')
        expect(await sonar.requestsTo('POST', '/customer_portal/email_lookup')).toHaveLength(0)
    })
})
