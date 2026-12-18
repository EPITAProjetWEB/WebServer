<?php

namespace App\Actions\Billing;

use App\Enums\AuditAction;
use App\Enums\PurchaseType;
use App\Models\Purchase;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Cashier\Cashier;

/**
 * Records a paid subscription period (first payment or renewal) and issues its invoice.
 *
 * Cashier keeps the subscription status in sync; this only keeps the
 * purchase history and the invoices. The Stripe invoice id makes it idempotent.
 */
class RecordSubscriptionPayment
{
    public function __construct(
        protected GenerateInvoice $generateInvoice,
        protected AuditLogger $auditLogger,
    ) {}

    /**
     * Record the payment, or return null when it is not a paid subscription invoice of a known user.
     *
     * @param  array<string, mixed>  $stripeInvoice  The Stripe invoice object.
     */
    public function handle(array $stripeInvoice): ?Purchase
    {
        $subscriptionId = $stripeInvoice['parent']['subscription_details']['subscription'] ?? $stripeInvoice['subscription'] ?? null;
        $user = Cashier::findBillable($stripeInvoice['customer'] ?? null);

        if ($subscriptionId === null
            || ($stripeInvoice['status'] ?? null) !== 'paid'
            || (int) ($stripeInvoice['amount_paid'] ?? 0) <= 0
            || ! $user instanceof User) {
            return null;
        }

        $existing = Purchase::query()->where('stripe_reference', $stripeInvoice['id'])->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            $purchase = DB::transaction(function () use ($stripeInvoice, $user): Purchase {
                $purchase = $user->purchases()->create([
                    'type' => PurchaseType::Subscription,
                    'description' => $this->describe($stripeInvoice),
                    'credits' => null,
                    'amount' => (int) $stripeInvoice['amount_paid'],
                    'currency' => $stripeInvoice['currency'],
                    'stripe_reference' => $stripeInvoice['id'],
                    'paid_at' => Carbon::createFromTimestamp($stripeInvoice['status_transitions']['paid_at'] ?? time()),
                ]);

                $this->generateInvoice->handle($purchase, GenerateInvoice::buyerFrom(
                    $user,
                    $stripeInvoice['customer_address'] ?? null,
                    $stripeInvoice['customer_name'] ?? null,
                ));

                return $purchase;
            });
        } catch (UniqueConstraintViolationException) {
            return Purchase::query()->where('stripe_reference', $stripeInvoice['id'])->firstOrFail();
        }

        $action = ($stripeInvoice['billing_reason'] ?? null) === 'subscription_create'
            ? AuditAction::SubscriptionStarted
            : AuditAction::SubscriptionRenewed;

        $this->auditLogger->log($action, $purchase, [
            'amount' => $purchase->amount,
            'currency' => $purchase->currency,
            'stripe_subscription' => $subscriptionId,
        ], user: $user);

        return $purchase;
    }

    /**
     * Describe the purchase with the billed period, e.g. "AI Unlimited subscription (Jan 18, 2027 – Feb 18, 2027)".
     *
     * @param  array<string, mixed>  $stripeInvoice
     */
    protected function describe(array $stripeInvoice): string
    {
        $name = __(':name subscription', ['name' => config('billing.subscription.name')]);
        $period = $stripeInvoice['lines']['data'][0]['period'] ?? null;

        if (! isset($period['start'], $period['end'])) {
            return $name;
        }

        return $name.' ('.Carbon::createFromTimestamp($period['start'])->format('M j, Y')
            .' – '.Carbon::createFromTimestamp($period['end'])->format('M j, Y').')';
    }
}
