<?php

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('the logs pages require the logs.view permission', function () {
    $log = AuditLog::factory()->create();
    $user = userWithPermissions(['documents.manage']);

    $this->actingAs($user)->get(route('logs.index'))->assertForbidden();
    $this->actingAs($user)->get(route('logs.show', $log))->assertForbidden();
    $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertDontSee(route('logs.index'));
});

test('administrators see the logs menu, the list and the details of an entry', function () {
    $administrator = userWithPermissions(['logs.view']);
    $log = AuditLog::factory()->create([
        'action' => AuditAction::DocumentUpdated,
        'subject_label' => 'Budget 2026',
        'properties' => ['title' => ['old' => 'Budget', 'new' => 'Budget 2026']],
    ]);

    $this->actingAs($administrator)->get(route('dashboard'))->assertSee(route('logs.index'));

    $this->actingAs($administrator)->get(route('logs.index'))
        ->assertOk()
        ->assertSee('Document updated')
        ->assertSee($log->user_email)
        ->assertSee('Budget 2026');

    $this->actingAs($administrator)->get(route('logs.show', $log))
        ->assertOk()
        ->assertSee($log->user_agent)
        ->assertSee('Budget → Budget 2026');
});

test('the details flag an entry whose user has been deleted', function () {
    $user = User::factory()->create(['name' => 'Ada', 'email' => 'ada@example.com']);
    $log = AuditLog::factory()->for($user)->create();
    $user->delete();

    $this->actingAs(userWithPermissions(['logs.view']))->get(route('logs.show', $log))
        ->assertOk()
        ->assertSee('ada@example.com')
        ->assertSee('Deleted user');
});

test('the list can be filtered by action, user, subject and date', function () {
    $this->travelTo('2026-12-01 10:00:00');
    AuditLog::factory()->for(User::factory()->state(['name' => 'Ada', 'email' => 'ada@example.com']))->create([
        'action' => AuditAction::DocumentDeleted,
        'subject_label' => 'Old report',
    ]);
    $this->travelTo('2026-12-15 10:00:00');
    AuditLog::factory()->for(User::factory()->state(['name' => 'Bob', 'email' => 'bob@example.com']))->create([
        'action' => AuditAction::UserLoggedIn,
        'subject_label' => 'New memo',
    ]);

    $component = Livewire::actingAs(userWithPermissions(['logs.view']))->test('pages::logs.index')
        ->assertSee('Old report')
        ->assertSee('New memo');

    $component->set('action', AuditAction::DocumentDeleted->value)->assertSee('Old report')->assertDontSee('New memo')->call('resetFilters');
    $component->set('user', 'bob@')->assertSee('New memo')->assertDontSee('Old report')->call('resetFilters');
    $component->set('subject', 'report')->assertSee('Old report')->assertDontSee('New memo')->call('resetFilters');
    $component->set('from', '2026-12-10')->assertSee('New memo')->assertDontSee('Old report')->call('resetFilters');
    $component->set('until', '2026-12-10')->assertSee('Old report')->assertDontSee('New memo')->call('resetFilters');
    $component->set('from', 'not-a-date')->assertSee('Old report')->assertSee('New memo');
});
