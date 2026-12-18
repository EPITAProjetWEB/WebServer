<?php

namespace Database\Seeders;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * Outside local development no user is seeded: the administrator is created with
     * `php artisan app:create-admin`, or is the first account to register.
     */
    public function run(): void
    {
        $this->call(RbacSeeder::class);

        if (! app()->environment('local', 'testing')) {
            return;
        }

        $user = User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $user->profiles()->attach(Profile::query()->where('code', 'admin')->firstOrFail());
    }
}
