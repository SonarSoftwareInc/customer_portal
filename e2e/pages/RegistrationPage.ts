import type { Locator, Page } from '@playwright/test'
import { Alerts } from './Alerts'

/** Step one of registering: ask for the link by giving the email address Sonar has on file. */
export class RegistrationPage {
    static readonly path = '/register'

    readonly email: Locator
    readonly submit: Locator
    readonly errors: Locator

    constructor(private readonly page: Page) {
        this.email = page.locator('#emailLookupForm #email')
        this.submit = page.locator('#emailLookupForm button[type="submit"]')
        this.errors = new Alerts(page).errors
    }

    async goto(): Promise<void> {
        await this.page.goto(RegistrationPage.path)
    }

    async requestLink(email: string): Promise<void> {
        await this.email.fill(email)
        await this.submit.click()
    }
}

/** Step two: the page behind the emailed link, where the username and password are chosen. */
export class CreateAccountPage {
    readonly form: Locator
    readonly email: Locator
    readonly username: Locator
    readonly password: Locator
    readonly passwordConfirmation: Locator
    readonly submit: Locator
    readonly errors: Locator
    readonly fieldErrors: Locator

    constructor(private readonly page: Page) {
        this.form = page.locator('#createForm')
        this.email = this.form.locator('#email')
        this.username = this.form.locator('#username')
        this.password = this.form.locator('#password')
        this.passwordConfirmation = this.form.locator('#password_confirmation')
        this.submit = this.form.locator('button[type="submit"]')
        this.errors = new Alerts(page).errors
        this.fieldErrors = this.form.locator('.error-help-block').filter({ hasText: /\S/ })
    }

    async create(details: { email: string; username: string; password: string }): Promise<void> {
        await this.email.fill(details.email)
        await this.username.fill(details.username)
        await this.password.fill(details.password)
        await this.passwordConfirmation.fill(details.password)
        await this.submit.click()
    }
}
