<?php

namespace App\Enums;

/**
 * Why a user's AI balances moved. The value is stored in the database.
 */
enum AiCreditMovementType: string
{
    case Usage = 'usage';
    case Purchase = 'purchase';
    case Adjustment = 'adjustment';

    /**
     * Get the human-readable name of the movement type.
     */
    public function label(): string
    {
        return match ($this) {
            self::Usage => __('AI request'),
            self::Purchase => __('Purchase'),
            self::Adjustment => __('Adjustment by an administrator'),
        };
    }

    /**
     * Get the badge color of the movement type.
     */
    public function color(): string
    {
        return match ($this) {
            self::Usage => 'zinc',
            self::Purchase => 'green',
            self::Adjustment => 'amber',
        };
    }
}
