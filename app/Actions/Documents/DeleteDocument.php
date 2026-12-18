<?php

namespace App\Actions\Documents;

use App\Models\Document;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a document, its stored file records and the files on the server.
 */
class DeleteDocument
{
    /**
     * Delete the document. Files are removed only once the rows are gone.
     */
    public function handle(Document $document): void
    {
        $storedFiles = $document->storedFiles();

        DB::transaction(function () use ($document, $storedFiles): void {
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
