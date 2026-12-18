<?php

namespace App\Models;

use App\Enums\AiCreditMovementType;
use Database\Factories\AiCreditMovementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One movement of a user's AI balances: an AI request, a purchase, or an
 * adjustment by an administrator. Deltas are signed.
 *
 * For an AI request, `covered_by` says what paid for it: a free request, a
 * credit, or the subscription (no balance changes then).
 *
 * @property int $id
 * @property int $user_id
 * @property AiCreditMovementType $type
 * @property int $free_requests_delta
 * @property int $credits_delta
 * @property string|null $covered_by
 * @property int|null $purchase_id
 * @property int|null $actor_id
 * @property string|null $reason
 * @property Carbon $created_at
 * @property-read User $user
 * @property-read Purchase|null $purchase
 * @property-read User|null $actor
 */
#[Fillable(['user_id', 'type', 'free_requests_delta', 'credits_delta', 'covered_by', 'purchase_id', 'actor_id', 'reason'])]
class AiCreditMovement extends Model
{
    /** @use HasFactory<AiCreditMovementFactory> */
    use HasFactory;

    public const string COVERED_BY_FREE_REQUEST = 'free_request';

    public const string COVERED_BY_CREDIT = 'credit';

    public const string COVERED_BY_SUBSCRIPTION = 'subscription';

    public const null UPDATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => AiCreditMovementType::class,
            'free_requests_delta' => 'integer',
            'credits_delta' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Get the user whose balances moved.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the purchase that added credits, for a purchase movement.
     *
     * @return BelongsTo<Purchase, $this>
     */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    /**
     * Get the administrator who made an adjustment.
     *
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /**
     * Describe what paid for an AI request, or a dash for other movements.
     */
    public function coveredByLabel(): string
    {
        return match ($this->covered_by) {
            self::COVERED_BY_FREE_REQUEST => __('a free request'),
            self::COVERED_BY_CREDIT => __('a purchased credit'),
            self::COVERED_BY_SUBSCRIPTION => __('the subscription'),
            default => '—',
        };
    }
}
