import { expect, test } from '../../support/fixtures'
import { settingsKey } from '../../support/settings'

/** Every page that can be opened without logging in. */
const PAGES = [
    { name: 'login', path: '/' },
    { name: 'register', path: '/register' },
    { name: 'forgotten password', path: '/reset' },
    { name: 'settings, locked', path: '/settings' },
]

/* See tests/customer/smoke.spec.ts: fail on anything the browser complains about. */
test.describe('every guest page loads cleanly', () => {
    for (const { name, path } of PAGES) {
        test(name, async ({ page, browserProblems }) => {
            const response = await page.goto(path)
            await page.waitForLoadState('networkidle')

            expect(response?.status(), `HTTP status of ${path}`).toBe(200)
            expect(browserProblems.unexpected()).toEqual([])
        })
    }

    test('settings, unlocked', async ({ page, browserProblems }) => {
        await page.goto('/settings')
        await page.locator('#authForm #key').fill(settingsKey())
        await page.locator('#authForm button[type="submit"]').click()
        await page.locator('#configForm').waitFor()
        await page.waitForLoadState('networkidle')

        expect(browserProblems.unexpected()).toEqual([])
    })

    test.fixme('the unlocked settings page loads nothing the Content Security Policy blocks', async ({
        page,
        browserProblems,
    }) => {
        // Known bug: the rich text editor for the login page message (TinyMCE)
        // draws part of its toolbar with a data: image, which the policy's
        // img-src 'self' blocks (app/Services/Csp/Policies/SonarCustomerPortalPolicy.php:23).
        await page.goto('/settings')
        await page.locator('#authForm #key').fill(settingsKey())
        await page.locator('#authForm button[type="submit"]').click()
        await page.locator('#configForm').waitFor()
        await page.waitForLoadState('networkidle')

        expect(browserProblems.cspViolations).toEqual([])
    })
})
