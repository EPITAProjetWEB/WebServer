<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Services\Documents\FileIntegrityVerifier;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ShowDocumentFileController extends Controller
{
    /**
     * Serve the displayable file (plain text or PDF) inline, so it can be embedded.
     */
    public function __invoke(Document $document, FileIntegrityVerifier $verifier): StreamedResponse
    {
        Gate::authorize('view', $document);

        abort_unless($verifier->verifyAll($document->storedFiles()), 409, 'This document has been corrupted and cannot be displayed.');

        $file = $document->file;
        $extension = $file->mime_type === 'application/pdf' ? 'pdf' : 'txt';

        return Storage::disk($file->disk)->response(
            $file->path,
            pathinfo($document->original_name, PATHINFO_FILENAME).'.'.$extension,
            [
                'Content-Type' => $file->mime_type === 'text/plain' ? 'text/plain; charset=UTF-8' : $file->mime_type,
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }
}
