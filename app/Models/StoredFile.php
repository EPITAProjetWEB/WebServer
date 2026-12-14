<?php

namespace App\Models;

use Database\Factories\StoredFileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * A physical file on the server, with the hash recorded when it was written.
 *
 * @property int $id
 * @property string $disk
 * @property string $path
 * @property string $hash
 * @property int $size
 * @property string $mime_type
 * @property bool $is_corrupted
 * @property Carbon|null $integrity_checked_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['disk', 'path', 'hash', 'size', 'mime_type', 'is_corrupted', 'integrity_checked_at'])]
class StoredFile extends Model
{
    /** @use HasFactory<StoredFileFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'is_corrupted' => 'boolean',
            'integrity_checked_at' => 'datetime',
        ];
    }

    /**
     * Get the absolute path of the file on the server.
     */
    public function absolutePath(): string
    {
        return Storage::disk($this->disk)->path($this->path);
    }

    /**
     * Delete the file from its disk, ignoring a file that is already gone.
     */
    public function deleteFromDisk(): void
    {
        $disk = Storage::disk($this->disk);

        if ($disk->exists($this->path)) {
            $disk->delete($this->path);
        }
    }
}
