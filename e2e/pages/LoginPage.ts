import type { Locator, Page } from '@playwright/test'

export class LoginPage {
    readonly username: Locator
    readonly password: Locator
    readonly submit: Locator
    readonly errors: Locator

    constructor(private readonly page: Page) {
        this.username = page.locator('#username')
        this.password = page.locator('#password')
        this.submit = page.locator('form[action] button[type="submit"]')
        this.errors = page.locator('.alerts')
    }

    async goto(): Promise<void> {
        await this.page.goto('/')
    }

    async login(username: string, password: string): Promise<void> {
        await this.username.fill(username)
        await this.password.fill(password)
        await this.submit.click()
    }
}
