<?php

namespace App\Actions\Documents;

use App\Models\Document;

/**
 * Updates the editable metadata of a document.
 */
class UpdateDocumentMetadata
{
    /**
     * Get the validation rules of the metadata, for the forms that call this action.
     *
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Update the title and the description of the document.
     */
    public function handle(Document $document, string $title, ?string $description): Document
    {
        $document->update([
            'title' => $title,
            'description' => $description,
        ]);

        return $document;
    }
}
