import type { Locator, Page } from '@playwright/test'

/** "Agreements": the contracts Sonar holds for the account. */
export class ContractsPage {
    static readonly path = '/portal/agreements'

    readonly rows: Locator

    constructor(private readonly page: Page) {
        this.rows = page.locator('table tbody tr')
    }

    async goto(): Promise<void> {
        await this.page.goto(ContractsPage.path)
    }

    row(name: string): Locator {
        return this.rows.filter({ hasText: name })
    }

    /** The link that downloads a signed agreement as a PDF. */
    download(id: number): Locator {
        return this.page.locator(`a[href$="/portal/agreements/${id}"]`)
    }
}
