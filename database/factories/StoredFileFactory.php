<?php

namespace Database\Factories;

use App\Models\StoredFile;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Writes real bytes to the documents disk, so the recorded hash matches the file.
 *
 * @extends Factory<StoredFile>
 */
class StoredFileFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return $this->withContents(fake()->paragraph(), 'txt', 'text/plain');
    }

    /**
     * Store a DOCX-like file, as kept for a converted upload.
     */
    public function docx(): static
    {
        return $this->state(fn (): array => $this->withContents(
            'PK fake docx '.fake()->sentence(),
            'original.docx',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ));
    }

    /**
     * Write the contents to the documents disk and describe the stored file.
     *
     * @return array<string, mixed>
     */
    protected function withContents(string $contents, string $extension, string $mimeType): array
    {
        $disk = (string) config('documents.disk');
        $path = 'factory/'.Str::ulid().'.'.$extension;

        Storage::disk($disk)->put($path, $contents);

        return [
            'disk' => $disk,
            'path' => $path,
            'hash' => hash('sha256', $contents),
            'size' => strlen($contents),
            'mime_type' => $mimeType,
            'is_corrupted' => false,
            'integrity_checked_at' => null,
        ];
    }
}
