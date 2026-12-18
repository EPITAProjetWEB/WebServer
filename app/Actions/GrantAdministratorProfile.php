<?php

namespace App\Actions;

use App\Models\User;
use App\Services\AdministratorSetup;

class GrantAdministratorProfile
{
    public function __construct(public GrantProfile $grantProfile, public AdministratorSetup $administratorSetup) {}

    /**
     * Give the user the administrator profile.
     *
     * The setup token is discarded, since the server now has an administrator.
     */
    public function handle(User $user): void
    {
        $this->grantProfile->handle($user, 'admin');

        $this->administratorSetup->complete();
    }
}
