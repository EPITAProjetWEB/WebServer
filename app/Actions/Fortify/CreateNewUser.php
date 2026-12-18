<?php

namespace App\Actions\Fortify;

use App\Actions\GrantAdministratorProfile;
use App\Actions\GrantProfile;
use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use App\Services\AdministratorSetup;
use Closure;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    public function __construct(
        public GrantAdministratorProfile $grantAdministratorProfile,
        public AdministratorSetup $administratorSetup,
        public GrantProfile $grantProfile,
    ) {}

    /**
     * Validate and create a newly registered user.
     *
     * While the server has no administrator, registering requires the setup token
     * written to the server logs, and the account becomes the administrator.
     * Every later account gets the standard user profile.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        $isAdministratorSetup = $this->administratorSetup->isPending();

        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
            ...($isAdministratorSetup ? ['setup_token' => $this->setupTokenRules()] : []),
        ])->validate();

        $user = User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
        ]);

        if ($isAdministratorSetup) {
            $this->grantAdministratorProfile->handle($user);
        } else {
            $this->grantProfile->handle($user, 'user');
        }

        return $user;
    }

    /**
     * Get the validation rules for the administrator setup token.
     *
     * @return array<int, Closure|string>
     */
    protected function setupTokenRules(): array
    {
        return [
            'required',
            function (string $attribute, mixed $value, Closure $fail): void {
                if (! $this->administratorSetup->isValidToken($value)) {
                    $fail(__('The setup token is invalid. You can find it in the server logs.'));
                }
            },
        ];
    }
}
