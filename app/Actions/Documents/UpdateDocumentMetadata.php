<?php

namespace App\Actions\Documents;

use App\Enums\AuditAction;
use App\Models\Document;
use App\Services\AuditLogger;

/**
 * Updates the editable metadata of a document.
 */
class UpdateDocumentMetadata
{
    public function __construct(public AuditLogger $auditLogger) {}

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
     *
     * The change is logged with the old and new values of the changed fields only.
     */
    public function handle(Document $document, string $title, ?string $description): Document
    {
        $document->fill([
            'title' => $title,
            'description' => $description,
        ]);

        $changes = [];

        foreach (array_keys($document->getDirty()) as $field) {
            $changes[$field] = ['old' => $document->getOriginal($field), 'new' => $document->getAttribute($field)];
        }

        if ($changes === []) {
            return $document;
        }

        $document->save();

        $this->auditLogger->log(AuditAction::DocumentUpdated, $document, $changes);

        return $document;
    }
}
