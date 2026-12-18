<?php

namespace App\Console\Commands;

use App\Actions\GrantAdministratorProfile;
use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

#[Signature('app:create-admin
    {--name= : The administrator\'s name}
    {--email= : The administrator\'s email address}
    {--password= : The administrator\'s password (prompted when omitted, which keeps it out of the shell history)}')]
#[Description('Create a user with the administrator profile')]
class CreateAdministrator extends Command
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Execute the console command.
     */
    public function handle(GrantAdministratorProfile $grantAdministratorProfile): int
    {
        $name = $this->option('name') ?? text('Name', required: true);
        $email = $this->option('email') ?? text('Email address', required: true);

        if ($this->option('password') !== null) {
            $password = $passwordConfirmation = $this->option('password');
        } else {
            $password = password('Password', required: true);
            $passwordConfirmation = password('Confirm password', required: true);
        }

        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
        ], [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $user = DB::transaction(function () use ($name, $email, $password, $grantAdministratorProfile): User {
            $user = User::create(['name' => $name, 'email' => $email, 'password' => $password]);
            $user->forceFill(['email_verified_at' => now()])->save();

            $grantAdministratorProfile->handle($user);

            return $user;
        });

        $this->components->info("Administrator {$user->email} created.");

        return self::SUCCESS;
    }
}
