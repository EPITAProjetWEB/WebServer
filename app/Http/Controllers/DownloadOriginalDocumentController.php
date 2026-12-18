<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Models\Document;
use App\Services\AuditLogger;
use App\Services\Documents\FileIntegrityVerifier;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DownloadOriginalDocumentController extends Controller
{
    /**
     * Download the file as it was uploaded (the DOCX for a converted document).
     */
    public function __invoke(Document $document, FileIntegrityVerifier $verifier, AuditLogger $auditLogger): StreamedResponse
    {
        Gate::authorize('view', $document);

        abort_unless($verifier->verifyAll($document->storedFiles()), 409, 'This document has been corrupted and cannot be downloaded.');

        $file = $document->originalFile ?? $document->file;

        $auditLogger->log(AuditAction::DocumentDownloaded, $document, ['original_name' => $document->original_name]);

        return Storage::disk($file->disk)->download($file->path, $document->original_name, [
            'Content-Type' => $file->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
