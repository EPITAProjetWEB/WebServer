<?php

namespace App\Services\Documents;

use App\Models\StoredFile;
use Illuminate\Support\Facades\Storage;

/**
 * Compares a stored file with the hash recorded when it was written.
 */
class FileIntegrityVerifier
{
    /**
     * Recompute the file's hash and record whether it still matches.
     *
     * A missing file counts as corrupted. A file that matches again is no
     * longer flagged, so the flag always reflects the latest check.
     *
     * @return bool Whether the file is intact.
     */
    public function verify(StoredFile $storedFile): bool
    {
        $isIntact = $this->hashMatches($storedFile);

        $storedFile->forceFill([
            'is_corrupted' => ! $isIntact,
            'integrity_checked_at' => now(),
        ])->save();

        return $isIntact;
    }

    /**
     * Verify every given file, all of them even when one fails.
     *
     * @param  iterable<StoredFile>  $storedFiles
     * @return bool Whether all the files are intact.
     */
    public function verifyAll(iterable $storedFiles): bool
    {
        $allIntact = true;

        foreach ($storedFiles as $storedFile) {
            $allIntact = $this->verify($storedFile) && $allIntact;
        }

        return $allIntact;
    }

    /**
     * Determine whether the file exists and has the recorded hash.
     */
    protected function hashMatches(StoredFile $storedFile): bool
    {
        if (! Storage::disk($storedFile->disk)->exists($storedFile->path)) {
            return false;
        }

        $hash = hash_file('sha256', $storedFile->absolutePath());

        return $hash !== false && hash_equals($storedFile->hash, $hash);
    }
}
