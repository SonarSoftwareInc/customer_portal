import type { Locator, Page } from '@playwright/test'
import { Alerts } from './Alerts'

/** "Forgot username or password": ask for a reset link by email address. */
export class PasswordResetPage {
    static readonly path = '/reset'

    readonly email: Locator
    readonly submit: Locator
    readonly errors: Locator

    constructor(private readonly page: Page) {
        this.email = page.locator('#passwordResetForm #email')
        this.submit = page.locator('#passwordResetForm button[type="submit"]')
        this.errors = new Alerts(page).errors
    }

    async goto(): Promise<void> {
        await this.page.goto(PasswordResetPage.path)
    }

    async requestLink(email: string): Promise<void> {
        await this.email.fill(email)
        await this.submit.click()
    }
}

/** The page behind the emailed reset link, where the new password is chosen. */
export class NewPasswordPage {
    readonly form: Locator
    readonly email: Locator
    readonly password: Locator
    readonly passwordConfirmation: Locator
    readonly submit: Locator
    readonly errors: Locator

    constructor(private readonly page: Page) {
        this.form = page.locator('#passwordResetForm')
        this.email = this.form.locator('#email')
        this.password = this.form.locator('#password')
        this.passwordConfirmation = this.form.locator('#password_confirmation')
        this.submit = this.form.locator('button[type="submit"]')
        this.errors = new Alerts(page).errors
    }

    async reset(email: string, password: string): Promise<void> {
        await this.email.fill(email)
        await this.password.fill(password)
        await this.passwordConfirmation.fill(password)
        await this.submit.click()
    }
}
