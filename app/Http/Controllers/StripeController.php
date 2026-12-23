<?php

namespace App\Http\Controllers;

use App\Billing\PortalStripe;
use Illuminate\Http\Request;
use Stripe;

class StripeController extends Controller
{
    protected $stripe;

    public function __construct()
    {
        $this->stripe = new PortalStripe();
    }

    /**
     * Return the card details the Stripe card form needs from the PaymentMethod associated with ID
     *
     * @return mixed
     */
    public function paymentMethod(Request $request, string $id)
    {
        if (config('customer_portal.stripe_enabled') != 1) {
            abort(404);
        }

        try {
            $paymentMethod = $this->stripe->paymentMethod($id);
        } catch (Stripe\Exception\ApiErrorException $e) {
            return redirect()->back()->withErrors(utrans('errors.stripePaymentMethodNotFound'));
        }

        if ($paymentMethod === null) {
            abort(404);
        }

        // Only what public/assets/js/pages/billing/payment/page_stripe.js reads.
        return response()->json([
            'id' => $paymentMethod->id,
            'customer' => $paymentMethod->customer,
            'card' => [
                'brand' => $paymentMethod->card?->brand,
                'last4' => $paymentMethod->card?->last4,
                'exp_month' => $paymentMethod->card?->exp_month,
                'exp_year' => $paymentMethod->card?->exp_year,
            ],
            'billing_details' => [
                'address' => ['postal_code' => $paymentMethod->billing_details?->address?->postal_code],
            ],
        ]);
    }
}
