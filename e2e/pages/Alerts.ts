import type { Locator, Page } from '@playwright/test'

/**
 * The banners every page shows after a redirect: a green one for the flashed
 * "success" message and a red one listing errors.
 */
export class Alerts {
    readonly success: Locator
    readonly errors: Locator

    constructor(page: Page) {
        this.success = page.locator('.alerts-success')
        this.errors = page.locator('.alerts')
    }
}
