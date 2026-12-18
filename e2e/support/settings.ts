import { readFileSync } from 'node:fs'
import type { APIRequestContext } from '@playwright/test'
import { PORTAL_URL, SETTINGS_KEY_FILE } from '../config/env'

/** The key an administrator types to unlock /settings on this run of the portal. */
export function settingsKey(): string {
    return readFileSync(SETTINGS_KEY_FILE, 'utf8').trim()
}

export type SettingValues = Record<string, string | number>

/**
 * What every test starts from: a portal as a new install has it, with only
 * credit card payments switched on. The settings form rejects a save unless the
 * address and mail fields are filled in, so they are here too; no mail is ever
 * sent to that host because the suite runs the portal with MAIL_MAILER=log.
 */
export const BASELINE_SETTINGS: SettingValues = {
    url: PORTAL_URL,
    locale: 'en',
    mail_host: 'smtp.example.com',
    mail_port: 2525,
    mail_username: 'portal',
    mail_password: 'not-a-real-password',
    mail_encryption: 0,
    mail_from_address: 'portal@example.com',
    mail_from_name: 'Example ISP',
    isp_name: 'ISP',
    decimal_separator: '.',
    thousands_separator: ',',
    currency_symbol: '$',
    country: 'US',
    state: 'WI',
    login_page_message: '',
    password_strength_required: 1,
    data_usage_enabled: 0,
    contracts_enabled: 0,
    show_detailed_transactions: 0,
    credit_card_payments_enabled: 1,
    bank_payments_enabled: 0,
    stripe_enabled: 0,
    stripe_public_api_key: '',
    stripe_private_api_key: '',
    go_cardless_enabled: 0,
    go_cardless_access_token: '',
    go_cardless_currency_code: 'EUR',
    paypal_enabled: 0,
    paypal_api_client: '',
    paypal_api_client_secret: '',
    paypal_currency_code: 'USD',
    ticketing_enabled: 0,
    inbound_email_account_id: 1,
    ticket_group_id: 1,
    ticket_priority: 4,
    customer_service_contact_phone: '',
    customer_service_contact_email: '',
    company_address: '',
    transaction_currency: 'USD',
    return_refund_policy_link: '',
    privacy_policy_link: '',
    delivery_policy_link: '',
    consumer_data_privacy_policy_link: '',
    secure_checkout_policy_link: '',
    terms_and_conditions_link: '',
}

/**
 * Changes the portal's system settings the way an administrator's browser
 * does: it unlocks /settings with the settings key and submits the settings
 * form, over HTTP rather than by clicking through the page. Tests use it to put
 * the portal in the state they need (ticketing on, bank payments on, ...);
 * tests/guest/settings.spec.ts covers the page itself.
 *
 * Give it a request context of its own, so its session cookie is not the
 * customer's.
 */
export class PortalSettings {
    private unlocked = false

    constructor(private readonly request: APIRequestContext) {}

    /** Save the baseline settings with `overrides` on top. */
    async save(overrides: SettingValues = {}): Promise<void> {
        if (!this.unlocked) {
            await this.unlock()
        }

        const form = { ...BASELINE_SETTINGS, ...overrides, _token: await this.csrfToken() }
        const response = await this.request.post('/settings', { form, maxRedirects: 0 })
        if (response.status() !== 302) {
            throw new Error(`Saving the settings failed with HTTP ${response.status()}.`)
        }

        // A rejected save redirects back to the form as well; only the page tells the two apart.
        const page = await (await this.request.get('/settings')).text()
        if (page.includes('class="alerts"')) {
            throw new Error(`The settings form rejected ${JSON.stringify(overrides)}.`)
        }
    }

    private async unlock(): Promise<void> {
        const response = await this.request.post('/settings/auth', {
            form: { key: settingsKey(), _token: await this.csrfToken() },
        })
        const page = await response.text()
        if (!page.includes('id="configForm"')) {
            throw new Error('The settings key was not accepted; was the portal started by scripts/start-portal.sh?')
        }
        this.unlocked = true
    }

    private async csrfToken(): Promise<string> {
        const page = await (await this.request.get('/settings')).text()
        const token = /name="_token"[^>]*value="([^"]+)"/.exec(page)?.[1]
        if (!token) {
            throw new Error('No CSRF token found on /settings.')
        }
        return token
    }
}
