<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Models\Profile;
use App\Models\User;
use App\Services\AuditLogger;
use Database\Seeders\RbacSeeder;

class GrantProfile
{
    public function __construct(public RbacSeeder $rbacSeeder, public AuditLogger $auditLogger) {}

    /**
     * Give the user the profile with the given code.
     *
     * Seeds the RBAC permissions and profiles first when the profile is missing,
     * so a fresh production database only needs its migrations to be run.
     * The grant is logged only when the user did not have the profile yet.
     */
    public function handle(User $user, string $profileCode): void
    {
        $profile = Profile::query()->where('code', $profileCode)->first();

        if ($profile === null) {
            $this->rbacSeeder->run();

            $profile = Profile::query()->where('code', $profileCode)->firstOrFail();
        }

        $changes = $user->profiles()->syncWithoutDetaching([$profile->id]);
        $user->flushPermissionCodes();

        if ($changes['attached'] !== []) {
            $this->auditLogger->log(AuditAction::ProfileGranted, $user, ['profile' => $profile->code]);
        }
    }
}
