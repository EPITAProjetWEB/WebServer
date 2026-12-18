<?php

namespace Database\Factories;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AuditLog>
 */
class AuditLogFactory extends Factory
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
            'user_name' => fn (array $attributes): ?string => User::query()->whereKey($attributes['user_id'])->first()?->name,
            'user_email' => fn (array $attributes): ?string => User::query()->whereKey($attributes['user_id'])->first()?->email,
            'action' => fake()->randomElement(AuditAction::cases()),
            'subject_type' => null,
            'subject_id' => null,
            'subject_label' => null,
            'properties' => null,
            'ip_address' => fake()->ipv4(),
            'user_agent' => fake()->userAgent(),
        ];
    }

    /**
     * An action performed by the system, without a user.
     */
    public function system(): static
    {
        return $this->state(fn (): array => [
            'user_id' => null,
            'user_name' => null,
            'user_email' => null,
            'ip_address' => null,
            'user_agent' => null,
        ]);
    }
}
