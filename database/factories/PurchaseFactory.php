<?php

namespace Database\Factories;

use App\Enums\PurchaseType;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Purchase>
 */
class PurchaseFactory extends Factory
{
    /**
     * Define the model's default state: a starter credit pack.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => PurchaseType::CreditPack,
            'description' => 'Starter pack (10 AI credits)',
            'credits' => 10,
            'amount' => 200,
            'currency' => 'eur',
            'stripe_reference' => 'cs_test_'.fake()->unique()->regexify('[A-Za-z0-9]{24}'),
            'paid_at' => now(),
        ];
    }

    /**
     * One month of the unlimited subscription.
     */
    public function subscription(): static
    {
        return $this->state(fn (): array => [
            'type' => PurchaseType::Subscription,
            'description' => 'AI Unlimited subscription',
            'credits' => null,
            'amount' => 999,
            'stripe_reference' => 'in_'.fake()->unique()->regexify('[A-Za-z0-9]{24}'),
        ]);
    }
}
