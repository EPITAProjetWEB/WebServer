<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Services\Documents\FileIntegrityVerifier;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DownloadOriginalDocumentController extends Controller
{
    /**
     * Download the file as it was uploaded (the DOCX for a converted document).
     */
    public function __invoke(Document $document, FileIntegrityVerifier $verifier): StreamedResponse
    {
        Gate::authorize('view', $document);

        abort_unless($verifier->verifyAll($document->storedFiles()), 409, 'This document has been corrupted and cannot be downloaded.');

        $file = $document->originalFile ?? $document->file;

        return Storage::disk($file->disk)->download($file->path, $document->original_name, [
            'Content-Type' => $file->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
