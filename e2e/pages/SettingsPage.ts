import type { Locator, Page } from '@playwright/test'
import { Alerts } from './Alerts'

/** /settings, the administrator's page. It is locked until the settings key is entered. */
export class SettingsPage {
    static readonly path = '/settings'

    readonly key: Locator
    readonly unlockButton: Locator
    readonly form: Locator
    readonly save: Locator
    readonly errors: Locator

    constructor(private readonly page: Page) {
        this.key = page.locator('#authForm #key')
        this.unlockButton = page.locator('#authForm button[type="submit"]')
        this.form = page.locator('#configForm')
        this.save = page.getByRole('button', { name: 'Save Changes' })
        this.errors = new Alerts(page).errors
    }

    async goto(): Promise<void> {
        await this.page.goto(SettingsPage.path)
    }

    async unlock(key: string): Promise<void> {
        await this.key.fill(key)
        await this.unlockButton.click()
    }

    /**
     * A text field, drop-down or the like of the settings form, by its name.
     * (Not looked up inside the form: the page's markup leaves most of its
     * fields outside the <form> element they are submitted with.)
     */
    field(name: string): Locator {
        return this.page.locator(`#${name}`)
    }

    /**
     * An on/off setting. The checkbox itself is hidden behind a styled toggle,
     * so it is switched by clicking its label.
     */
    async setToggle(name: string, on: boolean): Promise<void> {
        const checkbox = this.field(name)
        if ((await checkbox.isChecked()) !== on) {
            await this.page.locator(`label[for="${name}"]`).click()
        }
    }
}
