<?php

namespace App\Actions\Billing;

use App\Enums\AuditAction;
use App\Exceptions\BillingActionException;
use App\Models\Subscription;
use App\Models\User;
use App\Services\AuditLogger;
use Stripe\Exception\ApiErrorException;

/**
 * Ends a complimentary subscription immediately, in Stripe and locally.
 *
 * Paid subscriptions are never touched: only their owner cancels them.
 */
class RevokeComplimentarySubscription
{
    public function __construct(protected AuditLogger $auditLogger) {}

    /**
     * Cancel the user's complimentary subscription now.
     *
     * @throws BillingActionException
     * @throws ApiErrorException
     */
    public function handle(User $user, User $administrator): void
    {
        $subscription = $user->subscription(config('billing.subscription.type'));

        if (! $subscription instanceof Subscription || ! $subscription->is_complimentary || ! $subscription->valid()) {
            throw new BillingActionException(__('This user has no complimentary subscription to revoke.'));
        }

        $subscription->cancelNow();

        $this->auditLogger->log(AuditAction::ComplimentarySubscriptionRevoked, $user, [
            'stripe_subscription' => $subscription->stripe_id,
        ], user: $administrator);
    }
}
