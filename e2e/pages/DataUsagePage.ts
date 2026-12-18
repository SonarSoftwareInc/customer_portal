import type { Locator, Page } from '@playwright/test'
import { Alerts } from './Alerts'

export class DataUsagePage {
    static readonly path = '/portal/data_usage'

    readonly buyMoreData: Locator
    /** The card with this billing period's usage against the cap. */
    readonly currentUsage: Locator
    readonly historyChart: Locator
    readonly success: Locator
    readonly errors: Locator

    constructor(private readonly page: Page) {
        const alerts = new Alerts(page)
        this.buyMoreData = page.locator('a[href$="/portal/data_usage/top_off"]')
        this.currentUsage = page.locator('.card', { has: page.locator('#usage-progressbar') })
        this.historyChart = page.locator('canvas#historicalUsage')
        this.success = alerts.success
        this.errors = alerts.errors
    }

    async goto(): Promise<void> {
        await this.page.goto(DataUsagePage.path)
    }
}

/** "Purchase additional data": choose how many top-offs to buy. */
export class TopOffPage {
    static readonly path = '/portal/data_usage/top_off'

    readonly quantity: Locator
    readonly summary: Locator
    readonly confirm: Locator

    constructor(private readonly page: Page) {
        const form = page.locator('#topOffForm')
        this.quantity = form.locator('#quantity')
        this.summary = form.locator('#calculatedAmount')
        this.confirm = form.locator('button[type="submit"]')
    }

    async goto(): Promise<void> {
        await this.page.goto(TopOffPage.path)
    }
}
