<?php

namespace App\Enums;

/**
 * What a purchase paid for. The value is stored in the database.
 */
enum PurchaseType: string
{
    case CreditPack = 'credit_pack';
    case Subscription = 'subscription';

    /**
     * Get the human-readable name of the purchase type.
     */
    public function label(): string
    {
        return match ($this) {
            self::CreditPack => __('Credit pack'),
            self::Subscription => __('Subscription'),
        };
    }
}
