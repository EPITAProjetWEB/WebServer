<?php

use App\Models\AiRequest;
use App\Models\Document;
use App\Models\StoredFile;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('guests are redirected to the login page', function () {
    $this->get(route('admin.users'))->assertRedirect(route('login'));
});

test('a user without the permission cannot open the users page', function () {
    $this->actingAs(User::factory()->create())->get(route('admin.users'))->assertForbidden();
});

test('a user with users.view can open the users page', function () {
    $this->actingAs(userWithPermissions(['users.view']))->get(route('admin.users'))->assertOk();
});

test('the users page lists the users and can search them', function () {
    User::factory()->create(['name' => 'Alice Martin', 'email' => 'alice@example.com']);
    User::factory()->create(['name' => 'Bob Durand', 'email' => 'bob@example.com']);

    $this->actingAs(userWithPermissions(['users.view']));

    Livewire::test('pages::admin.users')
        ->assertSee('Alice Martin')
        ->assertSee('Bob Durand')
        ->set('search', 'bob@')
        ->assertSee('Bob Durand')
        ->assertDontSee('Alice Martin');
});

test('an administrator can disable and enable an account', function () {
    $target = User::factory()->create();

    $this->actingAs(userWithPermissions(['users.view', 'users.manage']));

    Livewire::test('pages::admin.users')->call('toggleDisabled', $target->id);
    expect($target->fresh()->isDisabled())->toBeTrue();

    Livewire::test('pages::admin.users')->call('toggleDisabled', $target->id);
    expect($target->fresh()->isDisabled())->toBeFalse();
});

test('a user who can only view users cannot disable or delete accounts', function () {
    $target = User::factory()->create();

    $this->actingAs(userWithPermissions(['users.view']));

    Livewire::test('pages::admin.users')
        ->call('toggleDisabled', $target->id)
        ->assertForbidden();

    Livewire::test('pages::admin.users')
        ->call('confirmDeletion', $target->id)
        ->assertForbidden();

    expect($target->fresh())->not->toBeNull()
        ->and($target->fresh()->isDisabled())->toBeFalse();
});

test('an administrator cannot disable their own account', function () {
    $admin = userWithPermissions(['users.view', 'users.manage']);

    $this->actingAs($admin);

    Livewire::test('pages::admin.users')->call('toggleDisabled', $admin->id);

    expect($admin->fresh()->isDisabled())->toBeFalse();
});

test('an administrator can delete an account together with its documents and files', function () {
    Storage::fake('documents');

    $target = User::factory()->create();
    Document::factory()->count(2)->for($target, 'owner')->create();
    $fileIds = $target->documents()->pluck('file_id');

    $this->actingAs(userWithPermissions(['users.view', 'users.manage']));

    Livewire::test('pages::admin.users')
        ->call('confirmDeletion', $target->id)
        ->assertSet('userIdToDelete', $target->id)
        ->call('deleteUser')
        ->assertSet('userIdToDelete', null);

    expect(User::query()->find($target->id))->toBeNull()
        ->and(Document::query()->where('user_id', $target->id)->count())->toBe(0)
        ->and(StoredFile::query()->whereIn('id', $fileIds)->count())->toBe(0);
});

test('deleting an account keeps its AI requests for the cost history', function () {
    $target = User::factory()->create();
    $request = AiRequest::factory()->for($target)->create();

    $this->actingAs(userWithPermissions(['users.view', 'users.manage']));

    Livewire::test('pages::admin.users')
        ->call('confirmDeletion', $target->id)
        ->call('deleteUser');

    expect($request->fresh())->not->toBeNull()
        ->and($request->fresh()->user_id)->toBeNull();
});

test('an administrator cannot delete their own account from the admin area', function () {
    $admin = userWithPermissions(['users.view', 'users.manage']);

    $this->actingAs($admin);

    Livewire::test('pages::admin.users')
        ->call('confirmDeletion', $admin->id)
        ->call('deleteUser');

    expect($admin->fresh())->not->toBeNull();
});

test('a disabled user is signed out on their next request', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('dashboard'))->assertOk();

    $user->disable();

    $this->get(route('dashboard'))->assertRedirect(route('login'));

    expect(Auth::check())->toBeFalse();
});

test('a disabled user cannot sign in', function () {
    $user = User::factory()->disabled()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    $this->get(route('dashboard'))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => 'This account has been disabled.']);

    $this->assertGuest();
});

test('an enabled user can sign in again', function () {
    $user = User::factory()->disabled()->create();
    $user->enable();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    $this->assertAuthenticatedAs($user);
});

test('an administrator can create a user', function () {
    $this->actingAs(userWithPermissions(['users.view', 'users.manage']));

    Livewire::test('pages::admin.users')
        ->set('name', 'Carol Petit')
        ->set('email', 'Carol@Example.com')
        ->set('password', 'password')
        ->set('password_confirmation', 'password')
        ->call('createUser')
        ->assertHasNoErrors()
        ->assertSet('name', '')
        ->assertSet('password', '');

    $user = User::query()->where('email', 'carol@example.com')->firstOrFail();

    expect($user->name)->toBe('Carol Petit')
        ->and(Hash::check('password', $user->password))->toBeTrue()
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->isDisabled())->toBeFalse()
        ->and($user->profiles()->count())->toBe(0);
});

test('a created user can sign in', function () {
    $this->actingAs(userWithPermissions(['users.view', 'users.manage']));

    Livewire::test('pages::admin.users')
        ->set('name', 'Carol Petit')
        ->set('email', 'carol@example.com')
        ->set('password', 'password')
        ->set('password_confirmation', 'password')
        ->call('createUser');

    auth()->logout();

    $this->post(route('login.store'), ['email' => 'carol@example.com', 'password' => 'password']);

    $this->assertAuthenticated();
    $this->get(route('dashboard'))->assertOk();
});

test('creating a user validates the form', function () {
    User::factory()->create(['email' => 'taken@example.com']);

    $this->actingAs(userWithPermissions(['users.view', 'users.manage']));

    Livewire::test('pages::admin.users')
        ->set('name', '')
        ->set('email', 'taken@example.com')
        ->set('password', 'password')
        ->set('password_confirmation', 'different')
        ->call('createUser')
        ->assertHasErrors(['name', 'email', 'password']);
});

test('a user who can only view users cannot create users', function () {
    $this->actingAs(userWithPermissions(['users.view']));

    Livewire::test('pages::admin.users')
        ->set('name', 'Carol Petit')
        ->set('email', 'carol@example.com')
        ->set('password', 'password')
        ->set('password_confirmation', 'password')
        ->call('createUser')
        ->assertForbidden();

    expect(User::query()->where('email', 'carol@example.com')->exists())->toBeFalse();
});

test('an administrator with profiles.manage can create an administrator', function () {
    $this->seed(RbacSeeder::class);

    $this->actingAs(userWithPermissions(['users.view', 'users.manage', 'profiles.manage']));

    Livewire::test('pages::admin.users')
        ->set('name', 'Carol Petit')
        ->set('email', 'carol@example.com')
        ->set('password', 'password')
        ->set('password_confirmation', 'password')
        ->set('isAdministrator', true)
        ->call('createUser')
        ->assertHasNoErrors();

    $user = User::query()->where('email', 'carol@example.com')->firstOrFail();

    expect($user->hasProfile('admin'))->toBeTrue()
        ->and($user->can('users.manage'))->toBeTrue()
        ->and($user->can('costs.view'))->toBeTrue();
});

test('creating an administrator requires profiles.manage', function () {
    $this->seed(RbacSeeder::class);

    $this->actingAs(userWithPermissions(['users.view', 'users.manage']));

    Livewire::test('pages::admin.users')
        ->set('name', 'Carol Petit')
        ->set('email', 'carol@example.com')
        ->set('password', 'password')
        ->set('password_confirmation', 'password')
        ->set('isAdministrator', true)
        ->call('createUser')
        ->assertForbidden();

    expect(User::query()->where('email', 'carol@example.com')->exists())->toBeFalse();
});

test('an administrator can grant and remove administrator rights', function () {
    $this->seed(RbacSeeder::class);

    $target = User::factory()->create();

    $this->actingAs(userWithPermissions(['users.view', 'profiles.manage']));

    Livewire::test('pages::admin.users')->call('toggleAdministrator', $target->id);
    expect($target->hasProfile('admin'))->toBeTrue();

    Livewire::test('pages::admin.users')->call('toggleAdministrator', $target->id);
    expect($target->hasProfile('admin'))->toBeFalse();
});

test('administrator rights cannot be changed without profiles.manage', function () {
    $this->seed(RbacSeeder::class);

    $target = User::factory()->create();

    $this->actingAs(userWithPermissions(['users.view', 'users.manage']));

    Livewire::test('pages::admin.users')
        ->call('toggleAdministrator', $target->id)
        ->assertForbidden();

    expect($target->hasProfile('admin'))->toBeFalse();
});

test('an administrator cannot change their own administrator rights', function () {
    $this->seed(RbacSeeder::class);

    $admin = userWithPermissions(['users.view', 'profiles.manage']);

    $this->actingAs($admin);

    Livewire::test('pages::admin.users')->call('toggleAdministrator', $admin->id);

    expect($admin->profiles()->count())->toBe(1);
});
