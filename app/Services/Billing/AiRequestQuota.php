<?php

namespace App\Services\Billing;

use App\Enums\AiCreditMovementType;
use App\Exceptions\InsufficientAiCreditsException;
use App\Models\AiCreditMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;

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
     * Pay for one AI request and record it: nothing for subscribers,
     * otherwise a free request, otherwise a credit.
     *
     * Each decrement is conditional, so concurrent requests never drive a
     * balance below zero.
     *
     * @throws InsufficientAiCreditsException
     */
    public function consume(User $user): AiCreditMovement
    {
        if ($this->hasUnlimitedAccess($user)) {
            return $this->record($user, AiCreditMovement::COVERED_BY_SUBSCRIPTION);
        }

        $balances = [
            'free_ai_requests' => AiCreditMovement::COVERED_BY_FREE_REQUEST,
            'ai_credits' => AiCreditMovement::COVERED_BY_CREDIT,
        ];

        foreach ($balances as $balance => $coveredBy) {
            $movement = DB::transaction(function () use ($user, $balance, $coveredBy): ?AiCreditMovement {
                $decremented = User::query()
                    ->whereKey($user->getKey())
                    ->where($balance, '>', 0)
                    ->decrement($balance);

                return $decremented === 1 ? $this->record($user, $coveredBy) : null;
            });

            if ($movement !== null) {
                $user->refresh();

                return $movement;
            }
        }

        throw new InsufficientAiCreditsException(__('You have no AI requests left. Buy a credit pack or subscribe to continue.'));
    }

    /**
     * Record an AI request in the user's movements.
     */
    protected function record(User $user, string $coveredBy): AiCreditMovement
    {
        return $user->aiCreditMovements()->create([
            'type' => AiCreditMovementType::Usage,
            'free_requests_delta' => $coveredBy === AiCreditMovement::COVERED_BY_FREE_REQUEST ? -1 : 0,
            'credits_delta' => $coveredBy === AiCreditMovement::COVERED_BY_CREDIT ? -1 : 0,
            'covered_by' => $coveredBy,
        ]);
    }
}
