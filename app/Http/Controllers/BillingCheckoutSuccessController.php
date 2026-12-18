<?php

namespace App\Http\Controllers;

use App\Actions\Billing\FulfillCreditPackPurchase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Cashier\Cashier;
use Stripe\Exception\ApiErrorException;

class BillingCheckoutSuccessController extends Controller
{
    /**
     * Land back from Stripe Checkout.
     *
     * The webhook is the source of truth; fulfilling a paid credit pack here
     * too shows the new balance at once (and works without a webhook
     * listener in local development). Fulfilment is idempotent.
     */
    public function __invoke(Request $request, FulfillCreditPackPurchase $fulfillCreditPackPurchase): RedirectResponse
    {
        $sessionId = $request->string('session_id')->toString();

        try {
            $session = $sessionId === '' ? null : Cashier::stripe()->checkout->sessions->retrieve($sessionId);
        } catch (ApiErrorException) {
            $session = null;
        }

        abort_if($session === null || $session->customer !== $request->user()->stripe_id, 404);

        if ($session->mode === 'payment') {
            $purchase = $fulfillCreditPackPurchase->handle($session->toArray());

            $status = $purchase === null
                ? ['variant' => 'warning', 'text' => __('Your payment is being processed. Your credits will appear shortly.')]
                : ['variant' => 'success', 'text' => __(':credits AI credits added to your account.', ['credits' => $purchase->credits])];
        } else {
            $status = ['variant' => 'success', 'text' => __('Thank you for subscribing! Your subscription will be active in a few seconds.')];
        }

        return redirect()->route('billing.edit')->with('billing_status', $status);
    }
}
