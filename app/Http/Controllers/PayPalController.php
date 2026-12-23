<?php

namespace App\Http\Controllers;

use App\PaypalTemporaryToken;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\Factory;
use Illuminate\View\View;
use PayPal\Api\Amount;
use PayPal\Api\Payer;
use PayPal\Api\Payment;
use PayPal\Api\PaymentExecution;
use PayPal\Api\RedirectUrls;
use PayPal\Api\Sale;
use PayPal\Api\Transaction;
use PayPal\Auth\OAuthTokenCredential;
use PayPal\Rest\ApiContext;
use RuntimeException;
use SonarSoftware\CustomerPortalFramework\Controllers\AccountBillingController;

class PayPalController extends Controller
{
    private $currency;

    private $apiContext;

    /**
     * PayPalController constructor.
     */
    public function __construct()
    {
        $this->currency = config('customer_portal.paypal_currency_code');

        $this->apiContext = new ApiContext(
            new OAuthTokenCredential(
                config('customer_portal.paypal_api_client_id'),
                config('customer_portal.paypal_api_client_secret')
            )
        );

        $this->apiContext->setConfig([
            //You can set this to 'sandbox' if you want to test with a sandbox account
            'mode' => 'live',
            'log.LogEnabled' => true,
            'log.FileName' => storage_path('logs/paypal.log'),
            'log.LogLevel' => 'ERROR',
        ]);
    }

    /**
     * Generate the approval link for a PayPal payment
     *
     * @return mixed
     */
    public function generateApprovalLink($amountToPay)
    {
        if (config('customer_portal.paypal_enabled') !== true) {
            throw new RuntimeException('PayPal is not enabled in the customer portal configuration.');
        }

        $amountToPay = number_format($amountToPay, 2, '.', '');

        $payer = new Payer();
        $payer->setPaymentMethod('paypal');

        $amount = new Amount();
        $amount->setCurrency($this->currency)
            ->setTotal($amountToPay);

        $transaction = new Transaction();
        $transaction->setAmount($amount)
            ->setDescription(
                utrans('billing.paymentToCompany', ['company_name' => config('customer_portal.company_name')])
            )
            /*
             * This is not a payment on a specific invoice, so we'll just generate a unique string, which is what PayPal
             * requires.
             */
            ->setInvoiceNumber(uniqid('', true));

        $tempToken = new PaypalTemporaryToken(['account_id' => get_user()->account_id, 'token' => Str::random(32)]);
        $tempToken->save();

        $redirectUrls = new RedirectUrls();
        $redirectUrls
            ->setReturnUrl(
                action([PayPalController::class, 'completePayment'], ['temporary_token' => $tempToken->token])
            )
            ->setCancelUrl(
                action([PayPalController::class, 'cancelPayment'], ['temporary_token' => $tempToken->token])
            );

        $payment = new Payment();
        $payment->setIntent('sale')
            ->setPayer($payer)
            ->setRedirectUrls($redirectUrls)
            ->setTransactions([$transaction]);

        $payment->create($this->apiContext);

        // The return URL must carry the token before the payment exists, so the payment id is added afterwards.
        $tempToken->payment_id = $payment->getId();
        $tempToken->save();

        return $payment->getApprovalLink();
    }

    /**
     * Complete the PayPal payment
     */
    public function completePayment(Request $request, $temporaryToken): Factory|View
    {
        $token = PaypalTemporaryToken::where('token', '=', $temporaryToken)
            ->where('account_id', '=', get_user()->account_id)
            ->first();
        if ($token === null) {
            $error = utrans('errors.paypalTokenInvalid');

            return view('pages.paypal.error', compact('error'));
        }
        $token->delete();

        if ($request->input('paymentId') === null || $request->input('PayerID') === null) {
            $error = utrans('errors.missingPaypalInformation');

            return view('pages.paypal.error', compact('error'));
        }

        if ($request->input('paymentId') !== $token->payment_id) {
            $error = utrans('errors.paypalTokenInvalid');

            return view('pages.paypal.error', compact('error'));
        }

        try {
            $payment = Payment::get($request->input('paymentId'), $this->apiContext);
            $execution = new PaymentExecution();
            $execution->setPayerId($request->input('PayerID'));

            $payment->execute($execution, $this->apiContext);
            $payment = Payment::get($request->input('paymentId'), $this->apiContext);
        } catch (Exception $e) {
            $error = utrans('errors.paypalGenericError');

            return view('pages.paypal.error', compact('error'));
        }

        if (strtolower($payment->getState()) !== 'approved') {
            $error = utrans('errors.paymentNotApproved');

            return view('pages.paypal.error', compact('error'));
        }

        $sale = $this->completedSale($payment);
        if ($sale === null) {
            $error = utrans('errors.failedToApplyPaypalPayment');

            return view('pages.paypal.error', compact('error'));
        }

        //POST the payment back into Sonar for storage
        try {
            $accountBillingController = new AccountBillingController();
            $accountBillingController->storePayPalPayment(
                get_user()->account_id,
                $sale->getAmount()->getTotal(),
                $sale->getId()
            );
        } catch (Exception $e) {
            $error = utrans('errors.failedToApplyPaypalPayment');

            return view('pages.paypal.error', compact('error'));
        }

        $billingController = new BillingController;
        $billingController->clearBillingCache();

        return view('pages.paypal.success');
    }

    /**
     * The sale of the payment, if PayPal has completed it in the configured currency.
     * A pending sale (an eCheck, for example) has not collected the money yet.
     */
    private function completedSale(Payment $payment): ?Sale
    {
        $relatedResources = ($payment->getTransactions()[0] ?? null)?->getRelatedResources() ?? [];
        $sale = ($relatedResources[0] ?? null)?->getSale();
        if ($sale === null || strtolower((string) $sale->getState()) !== 'completed') {
            return null;
        }

        /** @var Amount|null $amount The SDK documents it as always set, but it is null if PayPal leaves it out. */
        $amount = $sale->getAmount();
        if ($amount === null) {
            return null;
        }

        $currency = (string) $amount->getCurrency();
        if ($currency === '' || strcasecmp($currency, (string) $this->currency) !== 0) {
            return null;
        }

        return $sale;
    }

    /**
     * This route is hit if the user cancels the payment from the PayPal site.
     */
    public function cancelPayment($temporaryToken): Factory|View
    {
        $token = PaypalTemporaryToken::where('token', '=', $temporaryToken)
            ->where('account_id', '=', get_user()->account_id)
            ->first();
        if ($token !== null) {
            $token->delete();
        }

        return view('pages.paypal.cancel');
    }
}
