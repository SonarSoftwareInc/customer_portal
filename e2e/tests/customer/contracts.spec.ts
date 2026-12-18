import { STUB_URL } from '../../config/env'
import { ContractsPage } from '../../pages/ContractsPage'
import { expect, test } from '../../support/fixtures'

const ACCOUNT = '/accounts/1001'
/** The agreements the fake Sonar API lists for the account. See stub/fixtures.mjs. */
const SIGNED = { id: 9001, name: 'Residential service agreement' }
const PENDING = { id: 9002, name: 'Equipment lease', key: 'pending-agreement-key' }

test.describe('agreements', () => {
    test.beforeEach(async ({ settings }) => {
        await settings.apply({ contracts_enabled: 1 })
    })

    test('lists signed agreements and those waiting for a signature', async ({ page }) => {
        const contractsPage = new ContractsPage(page)
        await contractsPage.goto()

        await expect(contractsPage.rows).toHaveCount(2)
        await expect(contractsPage.row(SIGNED.name)).toContainText('Signed')
        await expect(contractsPage.download(SIGNED.id)).toBeVisible()

        await expect(contractsPage.row(PENDING.name)).toContainText('Pending Signature')
        await expect(contractsPage.download(PENDING.id)).toHaveCount(0)
        // An agreement is signed on a page of the Sonar instance itself.
        await expect(contractsPage.row(PENDING.name).getByRole('link')).toHaveAttribute(
            'href',
            `${STUB_URL}/contract_signing/${PENDING.key}`,
        )
    })

    test('a signed agreement downloads as a PDF', async ({ page, sonar }) => {
        const contractsPage = new ContractsPage(page)
        await contractsPage.goto()

        const downloading = page.waitForEvent('download')
        await contractsPage.download(SIGNED.id).click()
        const download = await downloading

        expect(download.suggestedFilename()).toBe('contract.pdf')
        expect(await sonar.requestsTo('GET', `${ACCOUNT}/contracts/${SIGNED.id}/base64`)).toHaveLength(1)
    })

    test('says so when there are no agreements', async ({ page, sonar }) => {
        await sonar.respondWith('GET', `${ACCOUNT}/contracts`, [])
        const contractsPage = new ContractsPage(page)
        await contractsPage.goto()

        await expect(contractsPage.rows).toHaveCount(1)
        await expect(contractsPage.rows).toContainText('no agreements available')
    })
})
