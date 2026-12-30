import type { Locator, Page } from '@playwright/test'
import { Alerts } from './Alerts'

export class ProfilePage {
    static readonly path = '/portal/profile'

    readonly name: Locator
    readonly email: Locator
    readonly homePhone: Locator
    readonly mobilePhone: Locator
    readonly workPhone: Locator
    readonly fax: Locator
    readonly emailCurrentPassword: Locator
    readonly saveDetails: Locator
    readonly currentPassword: Locator
    readonly newPassword: Locator
    readonly newPasswordConfirmation: Locator
    readonly changePassword: Locator
    readonly language: Locator
    readonly success: Locator
    readonly errors: Locator
    readonly fieldErrors: Locator

    constructor(private readonly page: Page) {
        const details = page.locator('#profileForm')
        const password = page.locator('#passwordForm')
        const alerts = new Alerts(page)
        this.name = details.locator('#name')
        this.email = details.locator('#email_address')
        this.homePhone = details.locator('#home_phone')
        this.mobilePhone = details.locator('#mobile_phone')
        this.workPhone = details.locator('#work_phone')
        this.fax = details.locator('#fax')
        this.emailCurrentPassword = details.locator('#email_current_password')
        this.saveDetails = details.locator('button[type="submit"]')
        this.currentPassword = password.locator('#current_password')
        this.newPassword = password.locator('#new_password')
        this.newPasswordConfirmation = password.locator('#new_password_confirmation')
        this.changePassword = password.locator('button[type="submit"]')
        this.language = page.locator('select.languageSelector')
        this.success = alerts.success
        this.errors = alerts.errors
        this.fieldErrors = page.locator('.error-help-block').filter({ hasText: /\S/ })
    }

    async goto(): Promise<void> {
        await this.page.goto(ProfilePage.path)
    }

    async updatePassword(current: string, replacement: string, confirmation = replacement): Promise<void> {
        await this.currentPassword.fill(current)
        await this.newPassword.fill(replacement)
        await this.newPasswordConfirmation.fill(confirmation)
        await this.changePassword.click()
    }

    /** Pick a language; the page saves the choice and reloads itself in that language. */
    async switchLanguage(code: string): Promise<void> {
        const saved = this.page.waitForResponse(
            (response) => response.url().endsWith('/language') && response.request().method() === 'POST',
        )
        const reloaded = this.page.waitForEvent('load')
        await this.language.selectOption(code)
        await saved
        await reloaded
    }
}
