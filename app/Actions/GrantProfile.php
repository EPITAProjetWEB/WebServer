<?php

namespace App\Actions;

use App\Models\Profile;
use App\Models\User;
use Database\Seeders\RbacSeeder;

class GrantProfile
{
    public function __construct(public RbacSeeder $rbacSeeder) {}

    /**
     * Give the user the profile with the given code.
     *
     * Seeds the RBAC permissions and profiles first when the profile is missing,
     * so a fresh production database only needs its migrations to be run.
     */
    public function handle(User $user, string $profileCode): void
    {
        $profile = Profile::query()->where('code', $profileCode)->first();

        if ($profile === null) {
            $this->rbacSeeder->run();

            $profile = Profile::query()->where('code', $profileCode)->firstOrFail();
        }

        $user->profiles()->syncWithoutDetaching([$profile->id]);
        $user->flushPermissionCodes();
    }
}
