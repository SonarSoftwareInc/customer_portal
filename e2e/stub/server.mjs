/**
 * A stand-in for the Sonar v1 REST API, for end-to-end tests and local hacking.
 *
 *   node stub/server.mjs          (or: npm run stub)
 *
 * It answers the calls the portal makes with the data in fixtures.mjs, and has
 * a small control API under /__stub that tests use to inspect what the portal
 * sent and to make an endpoint misbehave:
 *
 *   GET  /__stub/health     liveness check
 *   GET  /__stub/requests   every API request received since the last reset
 *   POST /__stub/override   { method, path, status?, body? } - answer that
 *                           endpoint with this response until the next reset;
 *                           a status of 400 or more makes it an API error,
 *                           or with `lost` set, a proxy's HTML page
 *   POST /__stub/reset      forget recorded requests and overrides
 *
 * A request for an endpoint that is not listed in `routes` gets a 404 and is
 * reported on stderr, so a page that starts calling something new fails loudly.
 *
 * The API keeps no state: creating, changing or deleting something answers as
 * Sonar would, and the lists it serves stay the same. To show the result of a
 * change, a test overrides the list.
 */
import http from 'node:http'
import * as fixtures from './fixtures.mjs'

const port = Number(process.env.E2E_STUB_PORT ?? 8766)
const apiUsername = process.env.API_USERNAME ?? 'e2e-api-user'
const apiPassword = process.env.API_PASSWORD ?? 'e2e-api-password'
const expectedAuthorization = 'Basic ' + Buffer.from(`${apiUsername}:${apiPassword}`).toString('base64')

/** A paginated list: the portal keeps asking for pages until one comes back empty. */
const list = (items) => ({ page }) => (page > 1 ? [] : items)
const account = `/accounts/${fixtures.ACCOUNT_ID}`

class ApiError extends Error {
    constructor(status, message) {
        super(message)
        this.status = status
    }
}

/**
 * [method, path, handler]. The path is the exact path, or a RegExp for paths
 * that carry an id. A handler returns the `data` of the response.
 */
const routes = [
    ['POST', '/customer_portal/auth', ({ body }) => {
        if (body?.username === fixtures.customer.username && body?.password === fixtures.customer.password) {
            return fixtures.authenticatedUser
        }
        throw new ApiError(422, 'Invalid username or password.')
    }],
    ['GET', account, () => fixtures.account],
    ['GET', `${account}/contacts/${fixtures.CONTACT_ID}`, () => fixtures.contact],
    ['GET', `${account}/billing_details`, () => fixtures.billingDetails],
    ['GET', `${account}/invoices`, list(fixtures.invoices)],
    ['GET', `${account}/invoices/outstanding`, list(fixtures.invoices.filter((invoice) => invoice.remaining_due > 0))],
    ['GET', `${account}/transactions/debits`, list(fixtures.debits)],
    ['GET', `${account}/transactions/discounts`, list(fixtures.discounts)],
    ['GET', `${account}/transactions/payments`, list(fixtures.payments)],
    ['GET', `${account}/payment_methods`, list(fixtures.paymentMethods)],
    ['GET', `${account}/services`, list(fixtures.services)],
    ['GET', `${account}/usage_based_billing_policy_details`, () => fixtures.usagePolicy],
    ['GET', `${account}/data_usage_histories`, list(fixtures.dataUsageHistories)],

    // Registration and password reset
    ['POST', '/customer_portal/email_lookup', ({ body }) => {
        const email = String(body?.email_address ?? '').toLowerCase()
        if (email === fixtures.registrant.email_address) {
            return fixtures.registrant
        }
        if (email === fixtures.existingLogin.email_address) {
            if (body?.check_if_available) {
                throw new ApiError(422, 'That email address already has a login.')
            }
            return fixtures.existingLogin
        }
        throw new ApiError(404, 'No contact with that email address was found.')
    }],
    ['GET', `${account}/contacts/${fixtures.REGISTRANT_CONTACT_ID}`, () => fixtures.registrantContact],
    ['PATCH', `${account}/contacts/${fixtures.CONTACT_ID}`, () => fixtures.contact],
    ['PATCH', `${account}/contacts/${fixtures.REGISTRANT_CONTACT_ID}`, () => fixtures.registrantContact],

    // Invoices, payment methods and payments
    ['GET', new RegExp(`^${account}/invoices/\\d+/pdf$`), () => ({ base64: fixtures.pdfBase64 })],
    ['GET', `/accounts/credit_card_processors/${fixtures.ACCOUNT_ID}/enabled`, () => fixtures.creditCardProcessors],
    ['POST', `${account}/payment_methods`, () => fixtures.createdPaymentMethod],
    ['DELETE', new RegExp(`^${account}/payment_methods/\\d+$`), () => ({ success: true })],
    ['PATCH', new RegExp(`^${account}/payment_methods/\\d+/toggle_auto$`), ({ body }) => ({ auto: Boolean(body?.auto) })],
    ['POST', `${account}/transactions/payments`, () => fixtures.successfulPayment],
    ['POST', `${account}/transactions/one_time_credit_card_payment`, () => fixtures.successfulPayment],

    // Tickets
    ['GET', `${account}/tickets`, list(fixtures.tickets)],
    ['POST', '/tickets', () => fixtures.createdTicket],
    ['PATCH', /^\/tickets\/\d+$/, () => ({ success: true })],
    ['GET', /^\/tickets\/\d+\/ticket_replies$/, list(fixtures.ticketReplies)],
    ['POST', /^\/tickets\/\d+\/ticket_replies$/, () => fixtures.createdTicketReply],

    // Data usage and agreements
    ['POST', `${account}/top_off`, () => fixtures.purchasedTopOff],
    ['GET', `${account}/contracts`, list(fixtures.contracts)],
    ['GET', new RegExp(`^${account}/contracts/\\d+/base64$`), () => ({ base64: fixtures.pdfBase64 })],

    // The settings page
    ['GET', '/system/tickets/inbound_email_accounts', list(fixtures.inboundEmailAccounts)],
    ['GET', '/system/tickets/ticket_groups', list(fixtures.ticketGroups)],
    ['GET', /^\/system\/services\/\d+$/, () => fixtures.serviceDefinition],
]

/** A route's path is either the exact path or a pattern for paths that carry an id. */
const routeMatches = (routePath, path) => (routePath instanceof RegExp ? routePath.test(path) : routePath === path)

let requests = []
let overrides = []

const sameEndpoint = (entry, method, path) => entry.method === method && entry.path === path

function send(response, status, payload) {
    response.writeHead(status, { 'Content-Type': 'application/json' })
    response.end(JSON.stringify(payload))
}

const sendError = (response, status, message) =>
    send(response, status, { error: { status_code: status, message } })

async function readJson(request) {
    const chunks = []
    for await (const chunk of request) {
        chunks.push(chunk)
    }
    const text = Buffer.concat(chunks).toString('utf8')
    if (text === '') {
        return null
    }
    try {
        return JSON.parse(text)
    } catch {
        return text
    }
}

function handleControl(method, path, body, response) {
    if (method === 'GET' && path === '/__stub/health') {
        return send(response, 200, { ok: true })
    }
    if (method === 'GET' && path === '/__stub/requests') {
        return send(response, 200, requests)
    }
    if (method === 'POST' && path === '/__stub/reset') {
        requests = []
        overrides = []
        return send(response, 200, { ok: true })
    }
    if (method === 'POST' && path === '/__stub/override') {
        const override = {
            method: String(body?.method ?? 'GET').toUpperCase(),
            path: body?.path,
            status: body?.status ?? 200,
            body: body?.body,
            lost: body?.lost === true,
        }
        overrides = overrides.filter((entry) => !sameEndpoint(entry, override.method, override.path))
        overrides.push(override)
        return send(response, 200, { ok: true })
    }
    return sendError(response, 404, `Unknown control endpoint ${method} ${path}`)
}

function handleApi(method, path, url, body, request, response) {
    requests.push({ method, path, query: Object.fromEntries(url.searchParams), body })

    if (request.headers.authorization !== expectedAuthorization) {
        return sendError(response, 401, 'The fake Sonar API did not receive the expected API credentials.')
    }

    const page = Number(url.searchParams.get('page') ?? 1)

    const override = overrides.find((entry) => sameEndpoint(entry, method, path))
    if (override) {
        if (override.lost) {
            response.writeHead(override.status, { 'Content-Type': 'text/html' })
            return response.end('<html><body>Not from Sonar</body></html>')
        }
        if (override.status >= 400) {
            return sendError(response, override.status, override.body ?? 'Error forced by a test.')
        }
        // A list is one page long, like the lists in `routes`.
        const data = Array.isArray(override.body) && page > 1 ? [] : override.body
        return send(response, override.status, { data })
    }

    const route = routes.find(([routeMethod, routePath]) => routeMethod === method && routeMatches(routePath, path))
    if (!route) {
        console.error(`[fake Sonar API] UNHANDLED ${method} ${path} - add it to e2e/stub/server.mjs`)
        return sendError(response, 404, `The fake Sonar API has no route for ${method} ${path}.`)
    }

    try {
        return send(response, 200, { data: route[2]({ body, page }) })
    } catch (error) {
        if (error instanceof ApiError) {
            return sendError(response, error.status, error.message)
        }
        throw error
    }
}

const server = http.createServer(async (request, response) => {
    try {
        const url = new URL(request.url, `http://${request.headers.host}`)
        const method = request.method.toUpperCase()
        const body = await readJson(request)

        if (url.pathname.startsWith('/__stub/')) {
            return handleControl(method, url.pathname, body, response)
        }
        if (url.pathname.startsWith('/api/v1/')) {
            const path = url.pathname.slice('/api/v1'.length).replace(/\/+$/, '')
            return handleApi(method, path, url, body, request, response)
        }
        return sendError(response, 404, `Not found: ${url.pathname}`)
    } catch (error) {
        console.error('[fake Sonar API]', error)
        return sendError(response, 500, 'The fake Sonar API crashed; see its output.')
    }
})

for (const signal of ['SIGINT', 'SIGTERM']) {
    process.on(signal, () => server.close(() => process.exit(0)))
}

// Loopback only: this must never be reachable from another machine.
server.listen(port, '127.0.0.1', () => {
    console.log(`[fake Sonar API] listening on http://127.0.0.1:${port}`)
})
