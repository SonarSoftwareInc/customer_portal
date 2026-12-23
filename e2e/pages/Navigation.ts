import type { Locator, Page } from '@playwright/test'

/** The sidebar every page of the portal shows to a logged-in customer. */
export class Navigation {
    readonly sidebar: Locator
    readonly billing: Locator
    readonly tickets: Locator
    readonly dataUsage: Locator
    readonly contracts: Locator
    readonly profile: Locator
    readonly logOut: Locator
    /** The entry for the section that is open. */
    readonly selected: Locator

    constructor(page: Page) {
        this.sidebar = page.locator('#sidebar')
        const link = (href: string) => this.sidebar.locator(`a.nav-link[href$="${href}"]`)
        // Three routes lead to the billing page; links go to the first one registered.
        this.billing = link('/portal/billing')
        this.tickets = link('/portal/tickets')
        this.dataUsage = link('/portal/data_usage')
        this.contracts = link('/portal/agreements')
        this.profile = link('/portal/profile')
        this.logOut = this.sidebar.locator('form[action$="/logout"] button.nav-link')
        this.selected = this.sidebar.locator('a.nav-link.selected')
    }
}
