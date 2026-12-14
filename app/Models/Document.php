<?php

namespace App\Models;

use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A user's document: its metadata and the stored files behind it.
 *
 * The displayable file is always plain text or PDF; a converted DOCX keeps its
 * source in the original file.
 *
 * @property int $id
 * @property int $user_id
 * @property int $file_id
 * @property int|null $original_file_id
 * @property string $title
 * @property string|null $description
 * @property string $original_name
 * @property string $extracted_text
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $owner
 * @property-read StoredFile $file
 * @property-read StoredFile|null $originalFile
 */
#[Fillable(['user_id', 'file_id', 'original_file_id', 'title', 'description', 'original_name', 'extracted_text'])]
class Document extends Model
{
    /** @use HasFactory<DocumentFactory> */
    use HasFactory;

    /**
     * Get the user who owns the document.
     *
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Get the displayable file (plain text or PDF).
     *
     * @return BelongsTo<StoredFile, $this>
     */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }

    /**
     * Get the uploaded source file when it was converted (DOCX).
     *
     * @return BelongsTo<StoredFile, $this>
     */
    public function originalFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'original_file_id');
    }

    /**
     * Get every stored file of the document.
     *
     * @return list<StoredFile>
     */
    public function storedFiles(): array
    {
        return $this->originalFile === null ? [$this->file] : [$this->file, $this->originalFile];
    }

    /**
     * Determine whether any of the document's files has been flagged as corrupted.
     */
    public function isCorrupted(): bool
    {
        foreach ($this->storedFiles() as $storedFile) {
            if ($storedFile->is_corrupted) {
                return true;
            }
        }

        return false;
    }

    /**
     * Limit the query to the documents the user may see.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        if ($user->can('documents.manage_all')) {
            return;
        }

        if (! $user->can('documents.manage')) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereBelongsTo($user, 'owner');
    }
}
