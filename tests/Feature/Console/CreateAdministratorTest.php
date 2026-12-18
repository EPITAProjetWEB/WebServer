<?php

use App\Models\User;
use App\Services\AdministratorSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
});

test('the command creates a verified administrator on an empty database', function () {
    $this->artisan('app:create-admin', [
        '--name' => 'Ada Admin',
        '--email' => 'ada@example.com',
        '--password' => 'password',
    ])->assertSuccessful();

    $administrator = User::query()->where('email', 'ada@example.com')->firstOrFail();

    expect($administrator->hasProfile('admin'))->toBeTrue()
        ->and($administrator->can('users.manage'))->toBeTrue()
        ->and($administrator->hasVerifiedEmail())->toBeTrue();
});

test('the command prompts for the details that are not given as options', function () {
    $this->artisan('app:create-admin')
        ->expectsQuestion('Name', 'Ada Admin')
        ->expectsQuestion('Email address', 'ada@example.com')
        ->expectsQuestion('Password', 'password')
        ->expectsQuestion('Confirm password', 'password')
        ->assertSuccessful();

    expect(User::query()->where('email', 'ada@example.com')->firstOrFail()->hasProfile('admin'))->toBeTrue();
});

test('the command rejects an email address that is already taken', function () {
    User::factory()->create(['email' => 'ada@example.com']);

    $this->artisan('app:create-admin', [
        '--name' => 'Ada Admin',
        '--email' => 'ada@example.com',
        '--password' => 'password',
    ])->assertFailed();

    expect(User::query()->count())->toBe(1);
});

test('the command rejects mismatched passwords', function () {
    $this->artisan('app:create-admin', ['--name' => 'Ada Admin', '--email' => 'ada@example.com'])
        ->expectsQuestion('Password', 'password')
        ->expectsQuestion('Confirm password', 'different')
        ->assertFailed();

    expect(User::query()->exists())->toBeFalse();
});

test('the command discards the pending registration setup token', function () {
    app(AdministratorSetup::class)->token();

    $this->artisan('app:create-admin', [
        '--name' => 'Ada Admin',
        '--email' => 'ada@example.com',
        '--password' => 'password',
    ])->assertSuccessful();

    Storage::disk('local')->assertMissing(AdministratorSetup::TokenPath);
});
