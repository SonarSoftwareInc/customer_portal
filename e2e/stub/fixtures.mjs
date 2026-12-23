/**
 * The data the fake Sonar API serves. Everything here is made up.
 *
 * Field names follow what the portal reads from the Sonar v1 REST API through
 * sonarsoftwareinc/customer_portal_framework. When a page needs a field that is
 * missing here, add it here rather than special-casing it in a test.
 */

export const ACCOUNT_ID = 1001
export const CONTACT_ID = 2001

export const customer = {
    username: 'e2e.customer',
    password: 'correct-horse-battery',
}

/** What POST customer_portal/auth returns; the portal keeps it in the session. */
export const authenticatedUser = {
    account_id: ACCOUNT_ID,
    contact_id: CONTACT_ID,
    username: customer.username,
    contact_name: 'Ada Example',
    email_address: 'ada@example.com',
}

export const account = {
    id: ACCOUNT_ID,
    name: 'Ada Example',
    company_id: 1,
    account_status_id: 1,
}

export const contact = {
    id: CONTACT_ID,
    name: 'Ada Example',
    role: 'Account holder',
    email_address: 'ada@example.com',
    username: customer.username,
    phone_numbers: {
        mobile: { number: '5555550100', extension: null },
    },
}

export const billingDetails = {
    balance_due: 54.99,
    total_balance: 54.99,
    available_funds: 0,
    next_bill_date: '2030-01-01',
    next_bill_amount: 54.99,
    next_recurring_charge_amount: 54.99,
}

export const invoices = [
    {
        id: 3001,
        date: '2029-12-01',
        due_date: '2030-01-01',
        total_debits: 54.99,
        remaining_due: 54.99,
        child_remaining_due: 0,
        void: 0,
    },
    {
        id: 3000,
        date: '2029-11-01',
        due_date: '2029-12-01',
        total_debits: 54.99,
        remaining_due: 0,
        child_remaining_due: 0,
        void: 0,
    },
]

export const debits = [
    { id: 4001, amount: 54.99, date: '2029-12-01', taxes: 0, description: 'Fibre 500 internet' },
    { id: 4000, amount: 54.99, date: '2029-11-01', taxes: 0, description: 'Fibre 500 internet' },
]

export const discounts = []

export const payments = [
    { id: 5000, amount: 54.99, date: '2029-11-15', type: 'credit card', success: true, reversed: false },
]

export const paymentMethods = [
    {
        id: 6001,
        type: 'credit card',
        identifier: '4242',
        expiration_month: 12,
        expiration_year: 2099,
        auto: false,
        name_on_account: 'Ada Example',
    },
]

export const services = [
    { id: 7001, name: 'Fibre 500 internet', price_override: null, quantity: 1 },
]

export const usagePolicy = {
    has_policy: false,
    policy_cap_in_gigabytes: 0,
    rollover_available_in_bytes: 0,
    purchased_top_off_total_in_bytes: 0,
    allow_user_to_purchase_capacity: false,
}

export const dataUsageHistories = []

/*
 * Everything below was added for the end-to-end journeys. The fake API keeps
 * no state: an endpoint that changes something in Sonar answers with the
 * fixture below and the lists above stay as they are. A test that needs to see
 * the result of a change overrides the list (see /__stub/override).
 */

/** GET accounts/credit_card_processors/{account}/enabled: the card brands the processor takes. */
export const creditCardProcessors = [
    { id: 1, visa: true, mastercard: true, amex: false, discover: false },
]

/** A tiny but real PDF, served (base64 encoded) for invoices and signed contracts. */
export const pdfDocument = [
    '%PDF-1.4',
    '1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj',
    '2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj',
    '3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj',
    'trailer<</Root 1 0 R>>',
    '%%EOF',
    '',
].join('\n')

export const pdfBase64 = Buffer.from(pdfDocument, 'latin1').toString('base64')

/** What POST accounts/{account}/payment_methods returns for a new card or bank account. */
export const createdPaymentMethod = {
    id: 6003,
    type: 'credit card',
    identifier: '1111',
    expiration_month: 12,
    expiration_year: 2099,
    auto: false,
    name_on_account: 'Ada Example',
}

/** What the payment endpoints return when the payment goes through. */
export const successfulPayment = {
    id: 7001,
    success: true,
    response_message: 'Approved',
    transaction_id: 'e2e-transaction-1',
}

/**
 * A contact with an email address in Sonar but no portal login yet: the person
 * who registers. `registrant` is what customer_portal/email_lookup returns.
 *
 * The portal only accepts a registration email address whose domain really
 * receives mail (it looks up the domain's MX records), which rules out
 * example.com. The mailbox below is made up and nothing is ever sent to it.
 */
export const REGISTRANT_CONTACT_ID = 2002
export const REGISTRANT_EMAIL = 'e2e-registrant@sonar.software'

export const registrant = {
    account_id: ACCOUNT_ID,
    contact_id: REGISTRANT_CONTACT_ID,
    email_address: REGISTRANT_EMAIL,
    username: null,
}

export const registrantContact = {
    id: REGISTRANT_CONTACT_ID,
    name: 'Grace Example',
    role: 'Authorized user',
    email_address: REGISTRANT_EMAIL,
    username: null,
    phone_numbers: {},
}

/** What customer_portal/email_lookup returns for the customer who already has a login. */
export const existingLogin = {
    account_id: ACCOUNT_ID,
    contact_id: CONTACT_ID,
    email_address: 'ada@example.com',
    username: customer.username,
}

export const tickets = [
    {
        id: 8001,
        subject: 'Slow speeds in the evening',
        type: 'public',
        ticket_group_id: 1,
        user_id: null,
        assignee: 'accounts',
        assignee_id: ACCOUNT_ID,
        priority: 4,
        open: true,
        inbound_email_account_id: 1,
        email_address: 'ada@example.com',
        last_reply_incoming: false,
    },
    {
        id: 8000,
        subject: 'Router replacement',
        type: 'public',
        ticket_group_id: 1,
        user_id: null,
        assignee: 'accounts',
        assignee_id: ACCOUNT_ID,
        priority: 4,
        open: false,
        inbound_email_account_id: 1,
        email_address: 'ada@example.com',
        last_reply_incoming: true,
    },
    {
        // Internal tickets are never shown to the customer.
        id: 7999,
        subject: 'Internal note about this account',
        type: 'internal',
        ticket_group_id: 1,
        user_id: 1,
        assignee: 'accounts',
        assignee_id: ACCOUNT_ID,
        priority: 2,
        open: true,
        inbound_email_account_id: 1,
        email_address: 'ada@example.com',
        last_reply_incoming: false,
    },
]

export const ticketReplies = [
    {
        id: 8101,
        text: 'My connection slows to a crawl after 7pm.',
        incoming: true,
        author: 'Ada Example',
        author_email: 'ada@example.com',
        created_at: '2029-12-02 19:30:00',
    },
    {
        id: 8102,
        text: 'Thanks Ada, we are checking the tower that serves you.',
        incoming: false,
        author: 'Support',
        author_email: 'support@example.com',
        created_at: '2029-12-03 09:15:00',
    },
]

/** What POST tickets returns. */
export const createdTicket = { id: 8002 }

/** What POST tickets/{ticket}/ticket_replies returns. */
export const createdTicketReply = { id: 8103 }

/** The choices offered on the settings page for tickets opened from the portal. */
export const inboundEmailAccounts = [{ id: 1, name: 'Support inbox' }]
export const ticketGroups = [{ id: 1, name: 'Customer support' }]

/** What POST accounts/{account}/top_off returns. */
export const purchasedTopOff = { success: true }

export const contracts = [
    {
        id: 9001,
        contract_name: 'Residential service agreement',
        contact_id: CONTACT_ID,
        term_in_months: 12,
        acceptance_datetime: '2029-06-01 12:00:00',
        expiration_date: '2030-06-01',
        signer_name: 'Ada Example',
        unique_link_key: 'signed-agreement-key',
    },
    {
        id: 9002,
        contract_name: 'Equipment lease',
        contact_id: CONTACT_ID,
        term_in_months: 24,
        acceptance_datetime: null,
        expiration_date: null,
        signer_name: null,
        unique_link_key: 'pending-agreement-key',
    },
]

/** GET system/services/{service}: only asked for when an FCC label was uploaded for the service. */
export const serviceDefinition = { id: 7001, name: 'Fibre 500 internet', data_service: true }
