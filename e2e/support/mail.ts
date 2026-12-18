import { resolveMx } from 'node:dns/promises'
import { readFileSync, statSync } from 'node:fs'
import { expect } from '@playwright/test'
import { PORTAL_LOG } from '../config/env'

/**
 * The suite runs the portal with MAIL_MAILER=log, so an email is not sent but
 * written to the portal's log (.runtime/portal.log) in full. That log is the
 * only place the one-time links for registration and password reset ever
 * appear - the database holds them too, but the portal has no page that shows
 * them - so this is how a test "opens the email".
 *
 * Create a Mailbox before triggering the email: it only looks at what is
 * logged after that moment, so a link from an earlier test is never picked up.
 */
export class Mailbox {
    private readonly offset: number

    constructor() {
        this.offset = logSize()
    }

    /** Everything logged since this mailbox was created, with email line wrapping undone. */
    text(): string {
        const logged = readFileSync(PORTAL_LOG).subarray(this.offset).toString('utf8')
        // Emails are logged quoted-printable encoded: long lines are wrapped
        // with a trailing "=" and "=" itself is written as "=3D".
        return logged.replace(/=\r?\n/g, '').replace(/=3D/g, '=')
    }

    /**
     * The path of the one-time link in the email, for example
     * `linkPath('create')` gives "/create/<token>".
     */
    async linkPath(kind: 'create' | 'reset'): Promise<string> {
        const pattern = new RegExp(`https?://[^/\\s"<]+(/${kind}/[A-Za-z0-9]{32})`)
        let path: string | undefined
        await expect(() => {
            path = pattern.exec(this.text())?.[1]
            expect(path, `an email with a /${kind}/ link in ${PORTAL_LOG}`).toBeTruthy()
        }).toPass({ timeout: 5_000 })
        return path as string
    }

    /** The address the email was sent to. */
    recipient(): string | undefined {
        return /^To: .*?<?([^\s<>]+@[^\s<>]+)>?\s*$/m.exec(this.text())?.[1]
    }
}

function logSize(): number {
    try {
        return statSync(PORTAL_LOG).size
    } catch {
        return 0
    }
}

/** Whether DNS says the domain receives mail, which the portal requires of a registration address. */
export async function receivesMail(domain: string): Promise<boolean> {
    try {
        return (await resolveMx(domain)).some((record) => record.exchange !== '')
    } catch {
        return false
    }
}
