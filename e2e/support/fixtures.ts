import { test as base, expect, type APIRequestContext } from '@playwright/test'
import { STUB_URL } from '../config/env'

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

export const test = base.extend<{ sonar: SonarStub }>({
    sonar: [
        async ({ request }, use) => {
            const sonar = new SonarStub(request)
            await sonar.reset()
            await use(sonar)
        },
        { auto: true },
    ],
})

export { expect }
