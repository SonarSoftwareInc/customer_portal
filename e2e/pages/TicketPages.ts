import type { Locator, Page } from '@playwright/test'
import { Alerts } from './Alerts'

export class TicketsPage {
    static readonly path = '/portal/tickets'

    readonly rows: Locator
    readonly create: Locator
    readonly success: Locator
    readonly errors: Locator

    constructor(private readonly page: Page) {
        const alerts = new Alerts(page)
        this.rows = page.locator('table tbody tr')
        this.create = page.locator('a[href$="/portal/tickets/create"]')
        this.success = alerts.success
        this.errors = alerts.errors
    }

    async goto(): Promise<void> {
        await this.page.goto(TicketsPage.path)
    }

    /** The link that opens a ticket. */
    ticket(id: number): Locator {
        return this.page.locator(`a[href$="/portal/tickets/${id}"]`)
    }

    /** The table row of a ticket, with its subject and status. */
    row(id: number): Locator {
        return this.rows.filter({ has: this.ticket(id) })
    }
}

export class CreateTicketPage {
    static readonly path = '/portal/tickets/create'

    readonly subject: Locator
    readonly description: Locator
    readonly submit: Locator
    readonly errors: Locator
    readonly fieldErrors: Locator

    constructor(private readonly page: Page) {
        const form = page.locator('#ticketForm')
        this.subject = form.locator('#subject')
        this.description = form.locator('#description')
        this.submit = form.locator('#submitButton')
        this.errors = new Alerts(page).errors
        this.fieldErrors = form.locator('.error-help-block').filter({ hasText: /\S/ })
    }

    async goto(): Promise<void> {
        await this.page.goto(CreateTicketPage.path)
    }
}

export class TicketPage {
    readonly subject: Locator
    /** Every message in the conversation, oldest first. */
    readonly replies: Locator
    readonly reply: Locator
    readonly submit: Locator
    readonly success: Locator
    readonly errors: Locator

    constructor(private readonly page: Page) {
        const alerts = new Alerts(page)
        this.subject = page.locator('h4.card-title')
        this.replies = page.locator('.comment-right, .comment-left')
        this.reply = page.locator('#replyForm #reply')
        this.submit = page.locator('#replyForm #submitButton')
        this.success = alerts.success
        this.errors = alerts.errors
    }

    static path(id: number): string {
        return `${TicketsPage.path}/${id}`
    }

    async goto(id: number): Promise<void> {
        await this.page.goto(TicketPage.path(id))
    }
}
