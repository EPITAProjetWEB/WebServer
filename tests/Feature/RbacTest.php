<?php

use App\Models\Permission;
use App\Models\Profile;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

/**
 * Create a profile granting the given permission codes.
 *
 * @param  list<string>  $permissionCodes
 */
function profileWithPermissions(array $permissionCodes): Profile
{
    $profile = Profile::factory()->create();

    foreach ($permissionCodes as $code) {
        $profile->permissions()->attach(Permission::factory()->create(['code' => $code]));
    }

    return $profile;
}

test('a user is granted the permissions of their profile', function () {
    $user = User::factory()->create();
    $user->profiles()->attach(profileWithPermissions(['users.manage']));

    expect($user->can('users.manage'))->toBeTrue()
        ->and($user->can('users.delete'))->toBeFalse();
});

test('a user is granted the union of the permissions of all their profiles', function () {
    $user = User::factory()->create();
    $user->profiles()->attach([
        profileWithPermissions(['users.view'])->id,
        profileWithPermissions(['profiles.manage'])->id,
    ]);

    expect($user->can('users.view'))->toBeTrue()
        ->and($user->can('profiles.manage'))->toBeTrue()
        ->and($user->permissionCodes()->sort()->values()->all())->toBe(['profiles.manage', 'users.view']);
});

test('a user without profiles has no permissions', function () {
    Permission::factory()->create(['code' => 'users.manage']);

    expect(User::factory()->create()->can('users.manage'))->toBeFalse();
});

test('a user loses the permissions of a deleted profile', function () {
    $user = User::factory()->create();
    $profile = profileWithPermissions(['users.manage']);
    $user->profiles()->attach($profile);

    $profile->delete();

    expect($user->fresh()->can('users.manage'))->toBeFalse()
        ->and($user->profiles()->count())->toBe(0);
});

test('the can middleware only lets users with the permission through', function () {
    Route::middleware(['web', 'auth', 'can:users.manage'])->get('/rbac-protected', fn () => 'ok');

    $allowedUser = User::factory()->create();
    $allowedUser->profiles()->attach(profileWithPermissions(['users.manage']));

    $this->actingAs(User::factory()->create())->get('/rbac-protected')->assertForbidden();
    $this->actingAs($allowedUser)->get('/rbac-protected')->assertOk();
});

test('the admin profile is granted every administration permission', function () {
    $this->seed(RbacSeeder::class);

    $admin = User::factory()->create();
    $admin->profiles()->attach(Profile::query()->where('code', 'admin')->firstOrFail());

    foreach (['users.view', 'users.manage', 'documents.view', 'documents.manage', 'stats.view', 'costs.view'] as $code) {
        expect($admin->can($code))->toBeTrue();
    }

    $standardUser = User::factory()->create();
    $standardUser->profiles()->attach(Profile::query()->where('code', 'user')->firstOrFail());

    expect($standardUser->can('users.view'))->toBeFalse();
});

test('the rbac seeder gives the admin profile every permission and can run twice', function () {
    $this->seed(RbacSeeder::class);
    $this->seed(RbacSeeder::class);

    $admin = Profile::query()->where('code', 'admin')->firstOrFail();

    expect($admin->permissions()->count())->toBe(Permission::count())
        ->and(Permission::count())->toBeGreaterThan(0)
        ->and(Profile::query()->where('code', 'admin')->count())->toBe(1);
});
