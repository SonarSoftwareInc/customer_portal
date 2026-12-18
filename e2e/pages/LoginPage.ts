import type { Locator, Page } from '@playwright/test'
import { Alerts } from './Alerts'

export class LoginPage {
    static readonly path = '/'

    readonly heading: Locator
    readonly username: Locator
    readonly password: Locator
    readonly submit: Locator
    readonly errors: Locator
    readonly success: Locator
    /** Messages the form shows next to a field before anything is sent to the server. */
    readonly fieldErrors: Locator
    readonly language: Locator
    readonly registerLink: Locator
    readonly forgotLink: Locator

    constructor(private readonly page: Page) {
        const alerts = new Alerts(page)
        this.heading = page.locator('h1')
        this.username = page.locator('#username')
        this.password = page.locator('#password')
        this.submit = page.locator('form[action] button[type="submit"]')
        this.errors = alerts.errors
        this.success = alerts.success
        this.fieldErrors = page.locator('.error-help-block').filter({ hasText: /\S/ })
        this.language = page.locator('select.languageSelector')
        this.registerLink = page.locator('a[href$="/register"]')
        this.forgotLink = page.locator('a[href$="/reset"]')
    }

    async goto(): Promise<void> {
        await this.page.goto(LoginPage.path)
    }

    async login(username: string, password: string): Promise<void> {
        await this.username.fill(username)
        await this.password.fill(password)
        await this.submit.click()
    }

    /** Pick a language; the page saves the choice and reloads itself in that language. */
    async switchLanguage(code: string): Promise<void> {
        const saved = this.page.waitForResponse(
            (response) => response.url().endsWith('/language') && response.request().method() === 'POST',
        )
        await this.language.selectOption(code)
        await saved
        await this.page.locator(`html[lang="${code}"]`).waitFor({ state: 'attached' })
    }
}
