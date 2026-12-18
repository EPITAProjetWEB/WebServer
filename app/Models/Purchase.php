<?php

namespace App\Models;

use App\Enums\PurchaseType;
use Database\Factories\PurchaseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;

/**
 * A paid purchase: a credit pack or one period of the subscription.
 *
 * The Stripe reference (Checkout session or Stripe invoice id) is unique, so
 * a payment is never fulfilled twice. Amounts are in cents, VAT included.
 *
 * @property int $id
 * @property int|null $user_id
 * @property PurchaseType $type
 * @property string $description
 * @property int|null $credits
 * @property int $amount
 * @property string $currency
 * @property string $stripe_reference
 * @property Carbon $paid_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $user
 * @property-read Invoice|null $invoice
 */
#[Fillable(['user_id', 'type', 'description', 'credits', 'amount', 'currency', 'stripe_reference', 'paid_at'])]
class Purchase extends Model
{
    /** @use HasFactory<PurchaseFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PurchaseType::class,
            'credits' => 'integer',
            'amount' => 'integer',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * Get the amount formatted in the purchase currency, e.g. "€8.00".
     */
    public function formattedAmount(): string
    {
        return (string) Number::currency($this->amount / 100, in: strtoupper($this->currency), locale: 'en');
    }

    /**
     * Get the user who made the purchase.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the invoice issued for the purchase.
     *
     * @return HasOne<Invoice, $this>
     */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }
}
