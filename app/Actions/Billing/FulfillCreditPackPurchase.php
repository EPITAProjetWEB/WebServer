<?php

namespace App\Actions\Billing;

use App\Enums\AiCreditMovementType;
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
 * Credits a user for a paid credit pack Checkout session and issues its invoice.
 *
 * Called by the Stripe webhook and by the Checkout success page, possibly at
 * the same time: the unique Stripe reference makes the second call a no-op.
 */
class FulfillCreditPackPurchase
{
    public function __construct(
        protected GenerateInvoice $generateInvoice,
        protected AuditLogger $auditLogger,
    ) {}

    /**
     * Fulfil the session, or return null when it is not a paid credit pack of a known user.
     *
     * @param  array<string, mixed>  $session  The Stripe Checkout session object.
     */
    public function handle(array $session): ?Purchase
    {
        $pack = config('billing.packs.'.($session['metadata']['pack'] ?? ''));
        $user = Cashier::findBillable($session['customer'] ?? null);

        if (($session['mode'] ?? null) !== 'payment'
            || ($session['payment_status'] ?? null) !== 'paid'
            || ! is_array($pack)
            || ! $user instanceof User) {
            return null;
        }

        $existing = Purchase::query()->where('stripe_reference', $session['id'])->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            $purchase = DB::transaction(function () use ($session, $pack, $user): Purchase {
                $purchase = $user->purchases()->create([
                    'type' => PurchaseType::CreditPack,
                    'description' => __(':name (:credits AI credits)', ['name' => $pack['name'], 'credits' => $pack['credits']]),
                    'credits' => $pack['credits'],
                    'amount' => (int) $session['amount_total'],
                    'currency' => $session['currency'],
                    'stripe_reference' => $session['id'],
                    'paid_at' => Carbon::createFromTimestamp($session['created'] ?? time()),
                ]);

                User::query()->whereKey($user->getKey())->increment('ai_credits', $pack['credits']);

                $user->aiCreditMovements()->create([
                    'type' => AiCreditMovementType::Purchase,
                    'credits_delta' => $pack['credits'],
                    'purchase_id' => $purchase->id,
                ]);

                $this->generateInvoice->handle($purchase, GenerateInvoice::buyerFrom(
                    $user,
                    $session['customer_details']['address'] ?? null,
                    $session['customer_details']['name'] ?? null,
                ));

                return $purchase;
            });
        } catch (UniqueConstraintViolationException) {
            return Purchase::query()->where('stripe_reference', $session['id'])->firstOrFail();
        }

        $this->auditLogger->log(AuditAction::CreditsPurchased, $purchase, [
            'pack' => $session['metadata']['pack'],
            'credits' => $purchase->credits,
            'amount' => $purchase->amount,
            'currency' => $purchase->currency,
        ], user: $user);

        return $purchase;
    }
}
