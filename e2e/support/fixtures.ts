import {
    test as base,
    expect,
    request as playwrightRequest,
    type APIRequestContext,
    type BrowserContext,
} from '@playwright/test'
import { PORTAL_URL, STUB_URL } from '../config/env'
import { logInCustomer } from './customer'
import { isKnownProblem } from './known-problems'
import { PortalSettings, type SettingValues } from './settings'

export interface RecordedRequest {
    method: string
    path: string
    query: Record<string, string>
    body: unknown
}

/** Talks to the control API of the fake Sonar API (see stub/server.mjs). */
export class SonarStub {
    constructor(private readonly request: APIRequestContext) {}

    /** Forget recorded requests and overrides. Runs before every test. */
    async reset(): Promise<void> {
        await this.request.post(`${STUB_URL}/__stub/reset`)
    }

    /** Every request the portal has made to the API since the last reset. */
    async requests(): Promise<RecordedRequest[]> {
        return (await this.request.get(`${STUB_URL}/__stub/requests`)).json()
    }

    /** The requests the portal made to one endpoint, oldest first. */
    async requestsTo(method: string, path: string | RegExp): Promise<RecordedRequest[]> {
        return (await this.requests()).filter(
            (request) =>
                request.method === method &&
                (typeof path === 'string' ? request.path === path : path.test(request.path)),
        )
    }

    /** Make an endpoint return `body` as its data for the rest of this test. */
    async respondWith(method: string, path: string, body: unknown): Promise<void> {
        await this.request.post(`${STUB_URL}/__stub/override`, { data: { method, path, body } })
    }

    /** Make an endpoint fail for the rest of this test. */
    async failWith(method: string, path: string, status = 500, message?: string): Promise<void> {
        await this.request.post(`${STUB_URL}/__stub/override`, {
            data: { method, path, status, body: message },
        })
    }
}

/** Changes system settings for one test; they are put back when the test ends. */
export interface TestSettings {
    /** Save the baseline settings (support/settings.ts) with `overrides` on top. */
    apply(overrides: SettingValues): Promise<void>
}

/** Things a browser reports when a page is broken, collected while a test runs. */
export interface BrowserProblems {
    /** console.error output, which is also where the browser reports CSP violations. */
    consoleErrors: string[]
    /** Uncaught exceptions in page scripts. */
    pageErrors: string[]
    /** Requests to the portal that failed outright or came back with a 4xx/5xx. */
    failedRequests: string[]
    /** Content Security Policy violations, as the page's securitypolicyviolation event reports them. */
    cspViolations: string[]
    /** Every problem in one list. */
    all(): string[]
    /** Every problem that is not listed in support/known-problems.ts, for a single assertion. */
    unexpected(): string[]
}

/** Options a project in playwright.config.ts sets. */
export interface PortalOptions {
    /** Start every test logged in as the customer. */
    loggedIn: boolean
}

interface TestFixtures {
    sonar: SonarStub
    settings: TestSettings
    browserProblems: BrowserProblems
    blockInternet: void
}

interface WorkerFixtures {
    portalSettings: PortalSettings
}

/*
 * Every page of the portal loads Stripe.js from js.stripe.com, whether or not
 * Stripe is switched on. The suite must not depend on the internet, so any
 * request that leaves the portal is answered with an empty file. Every test's
 * own browser context gets this automatically; call it for a context a test
 * creates itself.
 */
export async function blockInternet(context: BrowserContext): Promise<void> {
    await context.route(
        (url) => url.protocol.startsWith('http') && !url.href.startsWith(PORTAL_URL),
        (route) => {
            const empty = emptyResponses[route.request().resourceType()]
            return empty ? route.fulfill({ status: 200, ...empty }) : route.abort('blockedbyclient')
        },
    )
}

const emptyResponses: Record<string, { contentType: string; body: string }> = {
    script: { contentType: 'application/javascript', body: '' },
    stylesheet: { contentType: 'text/css', body: '' },
}

export const test = base.extend<TestFixtures & PortalOptions, WorkerFixtures>({
    loggedIn: [false, { option: true }],

    storageState: async ({ loggedIn, storageState }, use) => {
        await use(loggedIn ? await logInCustomer() : storageState)
    },

    sonar: [
        async ({ request }, use) => {
            const sonar = new SonarStub(request)
            await sonar.reset()
            await use(sonar)
        },
        { auto: true },
    ],

    /*
     * The settings live in the portal's database, which outlives a test. Saving
     * the baseline when a worker starts means the first test, and the first
     * test after a failure (Playwright starts a new worker then), always find
     * the same portal.
     */
    portalSettings: [
        async ({}, use) => {
            const context = await playwrightRequest.newContext({ baseURL: PORTAL_URL })
            const portalSettings = new PortalSettings(context)
            await portalSettings.save()
            await use(portalSettings)
            await context.dispose()
        },
        { scope: 'worker', auto: true },
    ],

    settings: async ({ portalSettings }, use) => {
        let changed = false
        await use({
            async apply(overrides: SettingValues) {
                changed = true
                await portalSettings.save(overrides)
            },
        })
        if (changed) {
            await portalSettings.save()
        }
    },

    blockInternet: [
        async ({ context }, use) => {
            await blockInternet(context)
            await use()
        },
        { auto: true },
    ],

    browserProblems: async ({ page }, use) => {
        const consoleErrors: string[] = []
        const pageErrors: string[] = []
        const failedRequests: string[] = []
        const cspViolations: string[] = []

        await page.exposeBinding('__reportCspViolation', (_source, violation: string) => {
            cspViolations.push(`CSP: ${violation}`)
        })
        await page.addInitScript(() => {
            document.addEventListener('securitypolicyviolation', (event) => {
                const where = event.sourceFile ? ` at ${event.sourceFile}:${event.lineNumber}` : ''
                const report = (window as unknown as { __reportCspViolation: (violation: string) => void })
                    .__reportCspViolation
                report(`${event.effectiveDirective} blocked ${event.blockedURI || 'inline code'}${where} on ${document.location.pathname}`)
            })
        })

        page.on('console', (message) => {
            if (message.type() === 'error') {
                consoleErrors.push(`console: ${message.text()} (${message.location().url})`)
            }
        })
        page.on('pageerror', (error) => pageErrors.push(`uncaught: ${error.message}`))
        page.on('requestfailed', (request) => {
            // Leaving a page cancels whatever it was still loading.
            if (request.url().startsWith(PORTAL_URL) && request.failure()?.errorText !== 'net::ERR_ABORTED') {
                failedRequests.push(`${request.method()} ${request.url()}: ${request.failure()?.errorText}`)
            }
        })
        page.on('response', (response) => {
            if (response.url().startsWith(PORTAL_URL) && response.status() >= 400) {
                failedRequests.push(`${response.request().method()} ${response.url()}: HTTP ${response.status()}`)
            }
        })

        const all = () => [...cspViolations, ...consoleErrors, ...pageErrors, ...failedRequests]

        await use({
            consoleErrors,
            pageErrors,
            failedRequests,
            cspViolations,
            all,
            unexpected: () => all().filter((problem) => !isKnownProblem(problem)),
        })
    },
})

export { expect }
