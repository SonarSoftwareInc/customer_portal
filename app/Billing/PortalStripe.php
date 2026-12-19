<?php

namespace App\Billing;

use Illuminate\Support\Facades\Session;
use Stripe;

// This class is named to ensure there is never a clash between \Stripe.

class PortalStripe
{
    /** How many recent card forms (one Stripe customer each) can still look up their card. */
    private const REMEMBERED_CUSTOMERS = 5;

    public function __construct()
    {
        Stripe\Stripe::setApiKey(config('customer_portal.stripe_private_api_key'));
    }

    /**
     * Return a new Stripe\SetupIntent client secret
     */
    public function setupIntent(): string
    {
        $accountId = get_user()->account_id;

        $customer = Stripe\Customer::create([
            'metadata' => ['account_id' => $accountId],
        ]);

        // paymentMethod() only describes cards attached to a customer created here for this account.
        // Earlier ones are kept too, so a card form left open in another tab still works.
        $stored = Session::get('stripe_customers');
        $ids = is_array($stored) && ($stored['account_id'] ?? null) === $accountId ? $stored['ids'] : [];
        $ids = array_slice([...$ids, $customer->id], -self::REMEMBERED_CUSTOMERS);
        Session::put('stripe_customers', ['account_id' => $accountId, 'ids' => $ids]);

        $intent = Stripe\SetupIntent::create([
            'customer' => $customer->id,
            // The portal only collects cards. Without this, Stripe API versions from
            // 2023-08-16 on offer every payment method enabled in the Stripe dashboard.
            'allowed_payment_method_types' => ['card'],
        ]);

        return $intent->client_secret;
    }

    /**
     * Return a PaymentMethod by ID, or null unless it is attached to one of the
     * Stripe customers that setupIntent() recently created for the signed in account
     *
     * @throws Stripe\Exception\ApiErrorException if the request fails
     */
    public function paymentMethod(string $id): ?Stripe\PaymentMethod
    {
        $stored = Session::get('stripe_customers');

        if (! is_array($stored) || empty($stored['ids']) || ($stored['account_id'] ?? null) !== get_user()?->account_id) {
            return null;
        }

        $paymentMethod = Stripe\PaymentMethod::retrieve($id);

        return in_array($paymentMethod->customer, $stored['ids'], true) ? $paymentMethod : null;
    }
}
