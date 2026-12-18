<?php

namespace App\Actions\Billing;

use App\Enums\AiCreditMovementType;
use App\Enums\AuditAction;
use App\Exceptions\BillingActionException;
use App\Models\AiCreditMovement;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Lets an administrator add or remove a user's free requests and credits.
 */
class AdjustAiBalance
{
    public function __construct(protected AuditLogger $auditLogger) {}

    /**
     * Apply the signed deltas, refusing any that would make a balance negative.
     *
     * @throws BillingActionException
     */
    public function handle(User $user, int $freeRequestsDelta, int $creditsDelta, string $reason, User $administrator): AiCreditMovement
    {
        if ($freeRequestsDelta === 0 && $creditsDelta === 0) {
            throw new BillingActionException(__('Enter a number of free requests or credits to add or remove.'));
        }

        [$movement, $before, $after] = DB::transaction(function () use ($user, $freeRequestsDelta, $creditsDelta, $reason, $administrator): array {
            $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            $before = ['free_ai_requests' => $locked->free_ai_requests, 'ai_credits' => $locked->ai_credits];
            $after = [
                'free_ai_requests' => $before['free_ai_requests'] + $freeRequestsDelta,
                'ai_credits' => $before['ai_credits'] + $creditsDelta,
            ];

            if ($after['free_ai_requests'] < 0 || $after['ai_credits'] < 0) {
                throw new BillingActionException(__('A balance cannot become negative: the user has :free free requests and :credits credits.', [
                    'free' => $before['free_ai_requests'],
                    'credits' => $before['ai_credits'],
                ]));
            }

            $locked->forceFill($after)->save();

            $movement = $locked->aiCreditMovements()->create([
                'type' => AiCreditMovementType::Adjustment,
                'free_requests_delta' => $freeRequestsDelta,
                'credits_delta' => $creditsDelta,
                'actor_id' => $administrator->id,
                'reason' => $reason,
            ]);

            return [$movement, $before, $after];
        });

        $user->refresh();

        $changes = collect($after)
            ->filter(fn (int $value, string $field): bool => $value !== $before[$field])
            ->map(fn (int $value, string $field): array => ['old' => $before[$field], 'new' => $value])
            ->all();

        $this->auditLogger->log(AuditAction::AiBalanceAdjusted, $user, [...$changes, 'reason' => $reason], user: $administrator);

        return $movement;
    }
}
