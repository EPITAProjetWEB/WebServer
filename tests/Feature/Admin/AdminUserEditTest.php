<?php

use App\Models\Document;
use App\Models\Profile;
use App\Models\StoredFile;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('guests are redirected to the login page', function () {
    $this->get(route('admin.users.edit', User::factory()->create()))->assertRedirect(route('login'));
});

test('a user without users.view cannot open the edit page', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('admin.users.edit', User::factory()->create()))
        ->assertForbidden();
});

test('a user with users.view can open the edit page', function () {
    $target = User::factory()->create(['name' => 'Alice Martin']);

    $this->actingAs(userWithPermissions(['users.view']))
        ->get(route('admin.users.edit', $target))
        ->assertOk()
        ->assertSee('Alice Martin');
});

test('the users list links each name to its edit page', function () {
    $target = User::factory()->create();

    $this->actingAs(userWithPermissions(['users.view']));

    Livewire::test('pages::admin.users')
        ->assertSeeHtml('href="'.route('admin.users.edit', $target).'"');
});

test('an administrator can edit the personal information of a user', function () {
    $target = User::factory()->create();

    $this->actingAs(userWithPermissions(['users.view', 'users.manage']));

    Livewire::test('pages::admin.user-edit', ['user' => $target])
        ->assertSet('name', $target->name)
        ->set('name', 'Carol Petit')
        ->set('email', 'Carol.Petit@Example.com')
        ->call('updateInformation')
        ->assertHasNoErrors();

    expect($target->fresh())
        ->name->toBe('Carol Petit')
        ->email->toBe('carol.petit@example.com');
});

test('the email of a user must stay unique', function () {
    User::factory()->create(['email' => 'taken@example.com']);
    $target = User::factory()->create();

    $this->actingAs(userWithPermissions(['users.view', 'users.manage']));

    Livewire::test('pages::admin.user-edit', ['user' => $target])
        ->set('email', 'taken@example.com')
        ->call('updateInformation')
        ->assertHasErrors(['email']);
});

test('a user can keep their own email when saving', function () {
    $target = User::factory()->create();

    $this->actingAs(userWithPermissions(['users.view', 'users.manage']));

    Livewire::test('pages::admin.user-edit', ['user' => $target])
        ->set('name', 'Another name')
        ->call('updateInformation')
        ->assertHasNoErrors();
});

test('a user who can only view users cannot change them', function () {
    $target = User::factory()->create();

    $this->actingAs(userWithPermissions(['users.view']));

    Livewire::test('pages::admin.user-edit', ['user' => $target])
        ->set('name', 'Changed')
        ->call('updateInformation')
        ->assertForbidden();

    Livewire::test('pages::admin.user-edit', ['user' => $target])
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')
        ->call('updatePassword')
        ->assertForbidden();

    expect($target->fresh()->name)->toBe($target->name);
});

test('an administrator can set a new password for a user', function () {
    $target = User::factory()->create();

    $this->actingAs(userWithPermissions(['users.view', 'users.manage']));

    Livewire::test('pages::admin.user-edit', ['user' => $target])
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')
        ->call('updatePassword')
        ->assertHasNoErrors()
        ->assertSet('password', '');

    expect(Hash::check('new-password', $target->fresh()->password))->toBeTrue();
});

test('the new password must be confirmed', function () {
    $target = User::factory()->create();

    $this->actingAs(userWithPermissions(['users.view', 'users.manage']));

    Livewire::test('pages::admin.user-edit', ['user' => $target])
        ->set('password', 'new-password')
        ->set('password_confirmation', 'different')
        ->call('updatePassword')
        ->assertHasErrors(['password']);

    expect(Hash::check('password', $target->fresh()->password))->toBeTrue();
});

test('an administrator can change the profiles of a user', function () {
    $first = Profile::factory()->create();
    $second = Profile::factory()->create();
    $target = User::factory()->create();

    $this->actingAs(userWithPermissions(['users.view', 'profiles.manage']));

    Livewire::test('pages::admin.user-edit', ['user' => $target])
        ->set('profileIds', [(string) $first->id, (string) $second->id])
        ->call('updateProfiles');

    expect($target->profiles()->pluck('profiles.id')->all())->toEqualCanonicalizing([$first->id, $second->id]);

    Livewire::test('pages::admin.user-edit', ['user' => $target])
        ->set('profileIds', [(string) $first->id])
        ->call('updateProfiles');

    expect($target->profiles()->pluck('profiles.id')->all())->toBe([$first->id]);
});

test('changing profiles requires profiles.manage', function () {
    $profile = Profile::factory()->create();
    $target = User::factory()->create();

    $this->actingAs(userWithPermissions(['users.view', 'users.manage']));

    Livewire::test('pages::admin.user-edit', ['user' => $target])
        ->set('profileIds', [(string) $profile->id])
        ->call('updateProfiles')
        ->assertForbidden();

    expect($target->profiles()->count())->toBe(0);
});

test('an administrator cannot remove their own administrator profile', function () {
    $this->seed(RbacSeeder::class);

    $admin = userWithPermissions(['users.view', 'profiles.manage']);
    $admin->profiles()->attach(Profile::query()->where('code', 'admin')->firstOrFail());

    $this->actingAs($admin);

    Livewire::test('pages::admin.user-edit', ['user' => $admin])
        ->set('profileIds', [])
        ->call('updateProfiles');

    expect($admin->hasProfile('admin'))->toBeTrue();
});

test('an administrator can disable and enable an account from its page', function () {
    $target = User::factory()->create();

    $this->actingAs(userWithPermissions(['users.view', 'users.manage']));

    Livewire::test('pages::admin.user-edit', ['user' => $target])->call('toggleDisabled');
    expect($target->fresh()->isDisabled())->toBeTrue();

    Livewire::test('pages::admin.user-edit', ['user' => $target->fresh()])->call('toggleDisabled');
    expect($target->fresh()->isDisabled())->toBeFalse();
});

test('an administrator cannot disable or delete their own account from the edit page', function () {
    $admin = userWithPermissions(['users.view', 'users.manage']);

    $this->actingAs($admin);

    Livewire::test('pages::admin.user-edit', ['user' => $admin])
        ->call('toggleDisabled')
        ->call('deleteUser');

    expect($admin->fresh())->not->toBeNull()
        ->and($admin->fresh()->isDisabled())->toBeFalse();
});

test('an administrator can delete an account with its documents and files from its page', function () {
    Storage::fake('documents');

    $target = User::factory()->create();
    Document::factory()->count(2)->for($target, 'owner')->create();
    $fileIds = $target->documents()->pluck('file_id');

    $this->actingAs(userWithPermissions(['users.view', 'users.manage']));

    Livewire::test('pages::admin.user-edit', ['user' => $target])
        ->call('deleteUser')
        ->assertRedirect(route('admin.users'));

    expect(User::query()->find($target->id))->toBeNull()
        ->and(Document::query()->where('user_id', $target->id)->count())->toBe(0)
        ->and(StoredFile::query()->whereIn('id', $fileIds)->count())->toBe(0);
});
