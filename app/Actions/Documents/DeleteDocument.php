<?php

namespace App\Actions\Documents;

use App\Enums\AuditAction;
use App\Models\Document;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a document, its stored file records and the files on the server.
 */
class DeleteDocument
{
    public function __construct(public AuditLogger $auditLogger) {}

    /**
     * Delete the document. Files are removed only once the rows are gone.
     */
    public function handle(Document $document): void
    {
        $storedFiles = $document->storedFiles();

        DB::transaction(function () use ($document, $storedFiles): void {
            $this->auditLogger->log(AuditAction::DocumentDeleted, $document, [
                'original_name' => $document->original_name,
                'owner' => $document->owner->email,
            ]);

            $document->delete();

            foreach ($storedFiles as $storedFile) {
                $storedFile->delete();
            }
        });

        foreach ($storedFiles as $storedFile) {
            $storedFile->deleteFromDisk();
        }
    }
}
