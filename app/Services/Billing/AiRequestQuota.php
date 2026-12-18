<?php

namespace App\Services\Billing;

use App\Exceptions\InsufficientAiCreditsException;
use App\Models\User;

/**
 * Decides whether a user may make an AI request, and pays for it.
 *
 * Subscribers make unlimited requests. Everyone else spends their free
 * requests first, then their purchased credits.
 */
class AiRequestQuota
{
    /**
     * Determine whether the user has an active (or grace period) subscription.
     */
    public function hasUnlimitedAccess(User $user): bool
    {
        return $user->subscribed(config('billing.subscription.type'));
    }

    /**
     * Get the number of AI requests left, or null when they are unlimited.
     */
    public function remaining(User $user): ?int
    {
        if ($this->hasUnlimitedAccess($user)) {
            return null;
        }

        return $user->free_ai_requests + $user->ai_credits;
    }

    /**
     * Determine whether the user can make at least one more AI request.
     */
    public function canMakeRequest(User $user): bool
    {
        return $this->remaining($user) !== 0;
    }

    /**
     * Pay for one AI request: nothing for subscribers, otherwise a free
     * request, otherwise a credit.
     *
     * Each decrement is conditional, so concurrent requests never drive a
     * balance below zero.
     *
     * @throws InsufficientAiCreditsException
     */
    public function consume(User $user): void
    {
        if ($this->hasUnlimitedAccess($user)) {
            return;
        }

        foreach (['free_ai_requests', 'ai_credits'] as $balance) {
            $decremented = User::query()
                ->whereKey($user->getKey())
                ->where($balance, '>', 0)
                ->decrement($balance);

            if ($decremented === 1) {
                $user->refresh();

                return;
            }
        }

        throw new InsufficientAiCreditsException(__('You have no AI requests left. Buy a credit pack or subscribe to continue.'));
    }
}
