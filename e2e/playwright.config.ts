import { defineConfig, devices } from '@playwright/test'
import { PORTAL_URL, SERVER_ENV, STUB_URL } from './config/env'

export const AUTH_STATE = 'reports/.auth/customer.json'

export default defineConfig({
    testDir: './tests',
    outputDir: './reports/artifacts',

    /*
     * Every test talks to the same portal and the same fake Sonar API, and tests
     * may change how that API answers (see support/fixtures.ts). One worker keeps
     * those changes from leaking between tests running at the same time.
     */
    fullyParallel: false,
    workers: 1,

    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 1 : 0,

    reporter: process.env.CI
        ? [['github'], ['list'], ['html', { outputFolder: 'reports/html', open: 'never' }]]
        : [['list'], ['html', { outputFolder: 'reports/html', open: 'never' }]],

    use: {
        baseURL: PORTAL_URL,
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },

    projects: [
        { name: 'setup', testMatch: /.*\.setup\.ts/ },
        {
            name: 'guest',
            testMatch: /guest\/.*\.spec\.ts/,
            use: { ...devices['Desktop Chrome'] },
        },
        {
            name: 'customer',
            testMatch: /customer\/.*\.spec\.ts/,
            dependencies: ['setup'],
            use: { ...devices['Desktop Chrome'], storageState: AUTH_STATE },
        },
    ],

    webServer: [
        {
            name: 'fake Sonar API',
            command: 'node stub/server.mjs',
            url: `${STUB_URL}/__stub/health`,
            env: SERVER_ENV,
            reuseExistingServer: !process.env.CI,
            stdout: 'pipe',
        },
        {
            name: 'portal',
            command: 'bash scripts/start-portal.sh',
            url: PORTAL_URL,
            env: SERVER_ENV,
            reuseExistingServer: !process.env.CI,
            timeout: 180_000,
            stdout: 'pipe',
            // SIGTERM rather than the default SIGKILL, so a portal running in
            // Docker (E2E_PHP_DOCKER=1) has its container stopped as well.
            gracefulShutdown: { signal: 'SIGTERM', timeout: 10_000 },
        },
    ],
})
