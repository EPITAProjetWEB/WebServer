<?php

use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('a user without the permission cannot open the statistics page', function () {
    $this->actingAs(User::factory()->create())->get(route('admin.statistics'))->assertForbidden();
});

test('a user without the permission cannot open the AI costs page', function () {
    $this->actingAs(userWithPermissions(['stats.view']))->get(route('admin.costs'))->assertForbidden();
});

test('the statistics page counts users and documents', function () {
    User::factory()->count(2)->create();
    User::factory()->disabled()->create();
    Document::factory()->count(3)->for(User::factory()->create(), 'owner')->create();

    $this->actingAs(userWithPermissions(['stats.view']))
        ->get(route('admin.statistics'))
        ->assertOk();

    $statistics = Livewire::test('pages::admin.statistics')->get('statistics');

    expect($statistics['users'])->toBe(5)
        ->and($statistics['activeUsers'])->toBe(4)
        ->and($statistics['disabledUsers'])->toBe(1)
        ->and($statistics['documents'])->toBe(3);
});

test('the statistics only count recent activity in the last 30 days figures', function () {
    Document::factory()->create();
    Document::factory()->create(['created_at' => now()->subDays(60)]);

    $this->actingAs(userWithPermissions(['stats.view']));

    $statistics = Livewire::test('pages::admin.statistics')->get('statistics');

    expect($statistics['documents'])->toBe(2)
        ->and($statistics['newDocuments'])->toBe(1);
});

test('the AI figures of the statistics are hardcoded to zero for now', function () {
    $this->actingAs(userWithPermissions(['stats.view']));

    $statistics = Livewire::test('pages::admin.statistics')->get('statistics');

    expect($statistics['aiRequests'])->toBe(0)
        ->and($statistics['newAiRequests'])->toBe(0);
});

test('the AI costs page shows placeholder figures set to zero', function () {
    $this->actingAs(userWithPermissions(['costs.view']))
        ->get(route('admin.costs'))
        ->assertOk()
        ->assertSee('AI usage is not tracked yet')
        ->assertSee('$0.0000');

    $totals = Livewire::test('pages::admin.costs')->get('totals');

    expect($totals)->toBe(['requests' => 0, 'promptTokens' => 0, 'completionTokens' => 0, 'cost' => 0.0]);
});
