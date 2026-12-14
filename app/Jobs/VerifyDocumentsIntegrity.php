<?php

namespace App\Jobs;

use App\Models\StoredFile;
use App\Services\Documents\FileIntegrityVerifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Checks the hash of every stored file and flags the ones that changed.
 */
class VerifyDocumentsIntegrity implements ShouldQueue
{
    use Queueable;

    /**
     * Execute the job.
     */
    public function handle(FileIntegrityVerifier $verifier): void
    {
        StoredFile::query()->lazyById()->each(function (StoredFile $storedFile) use ($verifier): void {
            $wasCorrupted = $storedFile->is_corrupted;

            if (! $verifier->verify($storedFile) && ! $wasCorrupted) {
                Log::warning('Stored file failed its integrity check.', [
                    'stored_file_id' => $storedFile->id,
                    'path' => $storedFile->path,
                ]);
            }
        });
    }
}
