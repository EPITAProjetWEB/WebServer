<?php

namespace App\Actions\Billing;

use App\Enums\AuditAction;
use App\Exceptions\BillingActionException;
use App\Models\Subscription;
use App\Models\User;
use App\Services\AuditLogger;
use Carbon\CarbonInterface;
use Laravel\Cashier\Exceptions\IncompletePayment;
use Stripe\Exception\ApiErrorException;

/**
 * Gives a user the unlimited subscription for free.
 *
 * It is a real Stripe subscription with the 100% coupon: Stripe issues €0
 * invoices, so no purchase or invoice is recorded here. With an end date, Stripe
 * cancels it then (`cancel_at`); without one it lasts until revoked.
 */
class GrantComplimentarySubscription
{
    public function __construct(protected AuditLogger $auditLogger) {}

    /**
     * Create the subscription in Stripe and mark it as complimentary.
     *
     * @throws BillingActionException
     * @throws ApiErrorException
     * @throws IncompletePayment
     */
    public function handle(User $user, ?CarbonInterface $until, User $administrator): Subscription
    {
        $type = config('billing.subscription.type');
        $priceId = config('billing.subscription.price_id');
        $couponId = config('billing.subscription.complimentary_coupon');

        if (blank($priceId) || blank($couponId)) {
            throw new BillingActionException(__('Subscriptions are not configured: run php artisan billing:setup-stripe.'));
        }

        if ($user->subscription($type)?->valid()) {
            throw new BillingActionException(__('This user already has an active subscription.'));
        }

        /** @var Subscription $subscription */
        $subscription = $user->newSubscription($type, $priceId)
            ->withCoupon($couponId)
            ->withMetadata(['complimentary' => 'true', 'granted_by' => (string) $administrator->id])
            ->create(subscriptionOptions: $until === null ? [] : ['cancel_at' => $until->getTimestamp()]);

        $subscription->forceFill([
            'is_complimentary' => true,
            'granted_by_id' => $administrator->id,
            'ends_at' => $until,
        ])->save();

        $this->auditLogger->log(AuditAction::ComplimentarySubscriptionGranted, $user, [
            'until' => $until?->toDateString(),
            'stripe_subscription' => $subscription->stripe_id,
        ], user: $administrator);

        return $subscription;
    }
}
