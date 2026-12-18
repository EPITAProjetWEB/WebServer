<?php

namespace App\Listeners;

use App\Actions\Billing\FulfillCreditPackPurchase;
use App\Actions\Billing\RecordSubscriptionPayment;
use Laravel\Cashier\Events\WebhookReceived;

/**
 * Fulfils purchases from the Stripe webhooks that Cashier does not handle itself.
 *
 * Cashier keeps the subscriptions table in sync; this credits paid packs and
 * records every paid subscription period with its invoice.
 */
class HandleStripeWebhook
{
    public function __construct(
        protected FulfillCreditPackPurchase $fulfillCreditPackPurchase,
        protected RecordSubscriptionPayment $recordSubscriptionPayment,
    ) {}

    /**
     * Dispatch the webhook to the matching billing action.
     */
    public function handle(WebhookReceived $event): void
    {
        $object = $event->payload['data']['object'] ?? [];

        match ($event->payload['type'] ?? null) {
            'checkout.session.completed' => $this->fulfillCreditPackPurchase->handle($object),
            'invoice.payment_succeeded' => $this->recordSubscriptionPayment->handle($object),
            default => null,
        };
    }
}
