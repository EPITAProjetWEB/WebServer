<?php

namespace Database\Factories;

use App\Models\AiRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiRequest>
 */
class AiRequestFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'model' => fake()->randomElement(['claude-sonnet-5-5', 'claude-haiku-5-5']),
            'prompt_tokens' => fake()->numberBetween(200, 4000),
            'completion_tokens' => fake()->numberBetween(50, 1500),
            'estimated_cost' => fake()->randomFloat(6, 0.0001, 0.05),
        ];
    }
}
