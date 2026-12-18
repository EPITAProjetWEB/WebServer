<?php

use App\Actions\GrantProfile;
use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('a successful login and a logout are logged', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $this->post(route('logout'));

    expect(AuditLog::query()->orderBy('id')->pluck('action')->all())->toBe([AuditAction::UserLoggedIn, AuditAction::UserLoggedOut])
        ->and(AuditLog::query()->pluck('user_id')->unique()->all())->toBe([$user->id]);
});

test('a failed login is logged with the attempted email but never the password', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password']);

    $log = AuditLog::query()->sole();
    expect($log)
        ->action->toBe(AuditAction::LoginFailed)
        ->user_id->toBe($user->id)
        ->properties->toBe(['email' => $user->email])
        ->and(json_encode($log->getAttributes()))->not->toContain('wrong-password');
});

test('updating the password is logged without the password', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)->test('pages::settings.security')
        ->set('current_password', 'password')
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')
        ->call('updatePassword')
        ->assertHasNoErrors();

    expect(AuditLog::query()->sole())
        ->action->toBe(AuditAction::PasswordUpdated)
        ->user_id->toBe($user->id)
        ->properties->toBeNull();
});

test('updating the profile logs the old and new values', function () {
    $user = User::factory()->create(['name' => 'Ada', 'email' => 'ada@example.com']);

    Livewire::actingAs($user)->test('pages::settings.profile')
        ->set('name', 'Ada Lovelace')
        ->set('email', 'ada@example.com')
        ->call('updateProfileInformation');

    expect(AuditLog::query()->sole())
        ->action->toBe(AuditAction::ProfileUpdated)
        ->properties->toBe(['name' => ['old' => 'Ada', 'new' => 'Ada Lovelace']]);
});

test('deleting an account is logged and the entry survives the deletion', function () {
    $user = User::factory()->create(['email' => 'ada@example.com']);

    Livewire::actingAs($user)->test('pages::settings.delete-user-modal')
        ->set('password', 'password')
        ->call('deleteUser');

    $this->assertModelMissing($user);
    expect(AuditLog::query()->where('action', AuditAction::AccountDeleted)->sole())
        ->user_id->toBeNull()
        ->user_email->toBe('ada@example.com');
});

test('granting a profile is logged once', function () {
    $user = User::factory()->create();

    app(GrantProfile::class)->handle($user, 'user');
    app(GrantProfile::class)->handle($user, 'user');

    expect(AuditLog::query()->sole())
        ->action->toBe(AuditAction::ProfileGranted)
        ->subject_id->toBe($user->id)
        ->properties->toBe(['profile' => 'user']);
});

test('creating an administrator from the command line is logged', function () {
    Storage::fake('local');

    $this->artisan('app:create-admin', ['--name' => 'Ada', '--email' => 'ada@example.com', '--password' => 'password'])->assertSuccessful();

    expect(AuditLog::query()->orderBy('id')->pluck('action')->all())->toBe([AuditAction::ProfileGranted, AuditAction::AdministratorCreated])
        ->and(AuditLog::query()->pluck('user_id')->unique()->all())->toBe([null]);
});
