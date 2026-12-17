import { CreateTicketPage, TicketPage, TicketsPage } from '../../pages/TicketPages'
import { expect, test } from '../../support/fixtures'

/** The tickets the fake Sonar API lists for the account. See stub/fixtures.mjs. */
const OPEN_TICKET = 8001
const CLOSED_TICKET = 8000
const INTERNAL_TICKET = 7999

test.describe('tickets', () => {
    test.beforeEach(async ({ settings }) => {
        await settings.apply({ ticketing_enabled: 1, inbound_email_account_id: 1, ticket_group_id: 1, ticket_priority: 3 })
    })

    test('lists the account\'s public tickets with their status', async ({ page }) => {
        const ticketsPage = new TicketsPage(page)
        await ticketsPage.goto()

        await expect(ticketsPage.rows).toHaveCount(2)
        await expect(ticketsPage.row(OPEN_TICKET)).toContainText('Slow speeds in the evening')
        await expect(ticketsPage.row(OPEN_TICKET)).toContainText('Awaiting your response')
        await expect(ticketsPage.row(CLOSED_TICKET)).toContainText('Router replacement')
        await expect(ticketsPage.row(CLOSED_TICKET)).toContainText('Ticket closed')
        // Tickets Sonar marks as internal are for staff only.
        await expect(ticketsPage.ticket(INTERNAL_TICKET)).toHaveCount(0)
    })

    test('says so when there are no tickets', async ({ page, sonar }) => {
        await sonar.respondWith('GET', '/accounts/1001/tickets', [])
        const ticketsPage = new TicketsPage(page)
        await ticketsPage.goto()

        await expect(ticketsPage.rows).toHaveCount(1)
        await expect(ticketsPage.rows).toContainText('no tickets available')
    })

    test('a customer opens a ticket', async ({ page, sonar }) => {
        const ticketsPage = new TicketsPage(page)
        await ticketsPage.goto()
        await ticketsPage.create.click()
        await expect(page).toHaveURL(CreateTicketPage.path)

        const createTicketPage = new CreateTicketPage(page)
        await createTicketPage.subject.fill('No connection since this morning')
        await createTicketPage.description.fill('The router shows a red light and nothing loads.')
        await createTicketPage.submit.click()

        await expect(page).toHaveURL(TicketsPage.path)
        await expect(ticketsPage.success).toContainText('Ticket successfully created.')

        // The ticket goes to the inbox, group and priority chosen on the settings page...
        expect(await sonar.requestsTo('POST', '/tickets')).toMatchObject([
            {
                body: {
                    subject: 'No connection since this morning',
                    type: 'public',
                    assignee: 'accounts',
                    assignee_id: 1001,
                    email_address: 'ada@example.com',
                    inbound_email_account_id: 1,
                    ticket_group_id: 1,
                    priority: 3,
                },
            },
        ])
        // ...and the description becomes its first message (8002 is the id Sonar gave the ticket).
        expect(await sonar.requestsTo('POST', '/tickets/8002/ticket_replies')).toMatchObject([
            {
                body: {
                    text: 'The router shows a red light and nothing loads.',
                    incoming: true,
                    author: 'Ada Example',
                    author_email: 'ada@example.com',
                },
            },
        ])
    })

    test('a ticket needs a subject and a description', async ({ page, sonar }) => {
        const createTicketPage = new CreateTicketPage(page)
        await createTicketPage.goto()
        await createTicketPage.submit.click()

        await expect(createTicketPage.fieldErrors).toHaveText([
            'The subject field is required.',
            'The description field is required.',
        ])
        expect(await sonar.requestsTo('POST', '/tickets')).toHaveLength(0)
    })

    test('a ticket Sonar will not create is reported and what was typed is kept', async ({ page, sonar }) => {
        await sonar.failWith('POST', '/tickets', 422, 'The ticket group is invalid.')
        const createTicketPage = new CreateTicketPage(page)
        await createTicketPage.goto()
        await createTicketPage.subject.fill('No connection since this morning')
        await createTicketPage.description.fill('The router shows a red light.')
        await createTicketPage.submit.click()

        await expect(createTicketPage.errors).toBeVisible()
        await expect(page).toHaveURL(CreateTicketPage.path)
        await expect(createTicketPage.subject).toHaveValue('No connection since this morning')
    })

    test('a customer reads the conversation on a ticket', async ({ page }) => {
        const ticketsPage = new TicketsPage(page)
        await ticketsPage.goto()
        await ticketsPage.ticket(OPEN_TICKET).click()
        await expect(page).toHaveURL(TicketPage.path(OPEN_TICKET))

        const ticketPage = new TicketPage(page)
        await expect(ticketPage.subject).toHaveText('Slow speeds in the evening')
        await expect(ticketPage.replies).toHaveCount(2)
        await expect(ticketPage.replies.nth(0)).toContainText('You wrote')
        await expect(ticketPage.replies.nth(0)).toContainText('My connection slows to a crawl after 7pm.')
        await expect(ticketPage.replies.nth(1)).toContainText('ISP wrote')
        await expect(ticketPage.replies.nth(1)).toContainText('we are checking the tower')
    })

    test('a customer replies to a ticket', async ({ page, sonar }) => {
        const ticketPage = new TicketPage(page)
        await ticketPage.goto(OPEN_TICKET)
        await ticketPage.reply.fill('It happened again last night.')
        await ticketPage.submit.click()

        await expect(ticketPage.success).toContainText('Ticket reply successfully submitted.')
        await expect(page).toHaveURL(TicketPage.path(OPEN_TICKET))
        expect(await sonar.requestsTo('POST', `/tickets/${OPEN_TICKET}/ticket_replies`)).toMatchObject([
            {
                body: {
                    text: 'It happened again last night.',
                    incoming: true,
                    author: 'Ada Example',
                    author_email: 'ada@example.com',
                },
            },
        ])
        // A reply reopens the ticket.
        expect(await sonar.requestsTo('PATCH', `/tickets/${OPEN_TICKET}`)).toMatchObject([{ body: { open: true } }])
    })

    test('a ticket that is not the account\'s cannot be opened', async ({ page, sonar }) => {
        await page.goto(TicketPage.path(INTERNAL_TICKET))

        const ticketsPage = new TicketsPage(page)
        await expect(page).toHaveURL(TicketsPage.path)
        await expect(ticketsPage.errors).toBeVisible()
        expect(await sonar.requestsTo('GET', /ticket_replies$/)).toHaveLength(0)
    })
})
