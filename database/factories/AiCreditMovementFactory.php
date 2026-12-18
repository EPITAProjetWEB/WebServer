<?php

namespace Database\Factories;

use App\Enums\AiCreditMovementType;
use App\Models\AiCreditMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiCreditMovement>
 */
class AiCreditMovementFactory extends Factory
{
    /**
     * Define the model's default state: an AI request paid with a free request.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => AiCreditMovementType::Usage,
            'free_requests_delta' => -1,
            'credits_delta' => 0,
            'covered_by' => AiCreditMovement::COVERED_BY_FREE_REQUEST,
        ];
    }

    /**
     * An adjustment by an administrator.
     */
    public function adjustment(int $creditsDelta = 10): static
    {
        return $this->state(fn (): array => [
            'type' => AiCreditMovementType::Adjustment,
            'free_requests_delta' => 0,
            'credits_delta' => $creditsDelta,
            'covered_by' => null,
            'actor_id' => User::factory(),
            'reason' => 'Goodwill gesture',
        ]);
    }
}
