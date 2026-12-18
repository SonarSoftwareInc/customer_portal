/**
 * Everything the suite needs to know about its environment. The same variables
 * are read by stub/server.mjs and scripts/start-portal.sh, which Playwright
 * starts with the values below.
 */
import { fileURLToPath } from 'node:url'

const portalPort = process.env.E2E_PORTAL_PORT ?? '8765'
const stubPort = process.env.E2E_STUB_PORT ?? '8766'

export const PORTAL_URL = `http://127.0.0.1:${portalPort}`
export const STUB_URL = `http://127.0.0.1:${stubPort}`

/** Where scripts/start-portal.sh keeps the throwaway database and what the portal prints. */
const runtimeDir = fileURLToPath(new URL('../.runtime/', import.meta.url))

/** The portal's output: the request log, application errors, and every email it "sends". */
export const PORTAL_LOG = `${runtimeDir}portal.log`

/** The key that unlocks /settings, written by scripts/start-portal.sh on every start. */
export const SETTINGS_KEY_FILE = `${runtimeDir}settings-key`

/** Credentials the portal uses to call the (fake) Sonar API. */
export const API_USERNAME = 'e2e-api-user'
export const API_PASSWORD = 'e2e-api-password'

/** The one customer the fake Sonar API accepts. See stub/fixtures.mjs. */
export const CUSTOMER = {
    username: 'e2e.customer',
    password: 'correct-horse-battery',
}

/** Environment handed to both web servers. */
export const SERVER_ENV = {
    E2E_PORTAL_PORT: portalPort,
    E2E_STUB_PORT: stubPort,
    API_USERNAME,
    API_PASSWORD,
    SONAR_URL: STUB_URL,
}
