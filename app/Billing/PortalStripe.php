<?php

namespace App\Billing;

use Illuminate\Support\Facades\Session;
use Stripe;

// This class is named to ensure there is never a clash between \Stripe.

class PortalStripe
{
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

        // paymentMethod() only describes cards attached to this customer, and only to this account.
        Session::put('stripe_customer', ['account_id' => $accountId, 'id' => $customer->id]);

        $intent = Stripe\SetupIntent::create([
            'customer' => $customer->id,
            // The portal only collects cards. Without this, Stripe API versions from
            // 2023-08-16 on offer every payment method enabled in the Stripe dashboard.
            'allowed_payment_method_types' => ['card'],
        ]);

        return $intent->client_secret;
    }

    /**
     * Return a PaymentMethod by ID, or null unless it is attached to the
     * Stripe customer that setupIntent() created for the signed in account
     *
     * @throws Stripe\Exception\ApiErrorException if the request fails
     */
    public function paymentMethod(string $id): ?Stripe\PaymentMethod
    {
        $customer = Session::get('stripe_customer');

        if (! is_array($customer) || empty($customer['id']) || $customer['account_id'] !== get_user()?->account_id) {
            return null;
        }

        $paymentMethod = Stripe\PaymentMethod::retrieve($id);

        return $paymentMethod->customer === $customer['id'] ? $paymentMethod : null;
    }
}
