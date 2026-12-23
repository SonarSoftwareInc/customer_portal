import { request, type BrowserContextOptions } from '@playwright/test'
import { CUSTOMER, PORTAL_URL, STUB_URL } from '../config/env'

export type StorageState = Exclude<BrowserContextOptions['storageState'], string | undefined>

/**
 * Logs the customer in over HTTP and returns the browser state of that session.
 * Every test gets a session of its own, because changing or resetting the
 * password in one test ends the customer's other sessions.
 */
export async function logInCustomer(): Promise<StorageState> {
    const context = await request.newContext({ baseURL: PORTAL_URL })
    try {
        // The previous test may have left the fake Sonar API refusing logins.
        await context.post(`${STUB_URL}/__stub/reset`)

        const page = await (await context.get('/')).text()
        const token = /name="_token"[^>]*value="([^"]+)"/.exec(page)?.[1]
        const response = await context.post('/', {
            form: { ...CUSTOMER, language: 'en', _token: token ?? '' },
            maxRedirects: 0,
        })
        if (!response.headers()['location']?.includes('/portal/billing')) {
            throw new Error(`Logging the customer in failed with HTTP ${response.status()}.`)
        }

        return await context.storageState()
    } finally {
        await context.dispose()
    }
}
