<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Guards the creation of the server's first administrator through registration.
 *
 * While no administrator exists, the server generates a secret setup token and writes
 * it to the logs. Only someone who can read the logs can register the first account,
 * so the administrator role cannot be claimed by whoever reaches the page first.
 */
class AdministratorSetup
{
    /**
     * The path of the token file on the local disk.
     */
    public const TokenPath = 'administrator-setup-token';

    /**
     * Determine whether the server still has no administrator.
     */
    public function isPending(): bool
    {
        return User::query()
            ->whereHas('profiles', fn ($query) => $query->where('code', 'admin'))
            ->doesntExist();
    }

    /**
     * Get the setup token, generating it and writing it to the logs on first use.
     */
    public function token(): string
    {
        $token = Storage::disk('local')->get(self::TokenPath);

        if ($token !== null) {
            return $token;
        }

        $token = Str::random(40);

        Storage::disk('local')->put(self::TokenPath, $token);

        Log::warning("No administrator exists yet. Register the first account with this setup token to become administrator: {$token}");

        return $token;
    }

    /**
     * Determine whether the given value is the current setup token.
     */
    public function isValidToken(mixed $candidate): bool
    {
        return is_string($candidate) && hash_equals($this->token(), $candidate);
    }

    /**
     * Discard the setup token once an administrator exists.
     */
    public function complete(): void
    {
        Storage::disk('local')->delete(self::TokenPath);
    }
}
