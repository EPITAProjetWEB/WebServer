<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Cashier\Subscription as CashierSubscription;

/**
 * A Stripe subscription synced by Cashier.
 *
 * A complimentary one is a real Stripe subscription with a 100% coupon,
 * granted by an administrator: it is never billed.
 *
 * @property bool $is_complimentary
 * @property int|null $granted_by_id
 * @property-read User|null $grantedBy
 */
class Subscription extends CashierSubscription
{
    /**
     * Get the attributes that should be cast, on top of Cashier's `$casts`.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_complimentary' => 'boolean',
        ];
    }

    /**
     * Get the administrator who granted a complimentary subscription.
     *
     * @return BelongsTo<User, $this>
     */
    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by_id');
    }
}
