<?php

namespace Database\Factories;

use App\Models\Document;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Document>
 */
class DocumentFactory extends Factory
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
            'file_id' => StoredFile::factory(),
            'original_file_id' => null,
            'title' => fake()->sentence(3),
            'description' => fake()->optional()->paragraph(),
            'original_name' => fake()->slug(2).'.txt',
            'extracted_text' => fake()->paragraph(),
        ];
    }

    /**
     * A converted DOCX upload, which keeps its original file.
     */
    public function converted(): static
    {
        return $this->state(fn (): array => [
            'original_file_id' => StoredFile::factory()->docx(),
            'original_name' => fake()->slug(2).'.docx',
        ]);
    }
}
