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
