<?php

use App\Models\AiRequest;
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

test('the statistics page counts users, documents and AI requests', function () {
    User::factory()->count(2)->create();
    User::factory()->disabled()->create();
    Document::factory()->count(3)->for(User::factory()->create(), 'owner')->create();
    AiRequest::factory()->count(4)->create(['user_id' => null]);

    $this->actingAs(userWithPermissions(['stats.view']))
        ->get(route('admin.statistics'))
        ->assertOk();

    $component = Livewire::test('pages::admin.statistics');
    $statistics = $component->get('statistics');

    expect($statistics['users'])->toBe(5)
        ->and($statistics['activeUsers'])->toBe(4)
        ->and($statistics['disabledUsers'])->toBe(1)
        ->and($statistics['documents'])->toBe(3)
        ->and($statistics['aiRequests'])->toBe(4);
});

test('the statistics only count recent activity in the last 30 days figures', function () {
    Document::factory()->create();
    Document::factory()->create(['created_at' => now()->subDays(60)]);

    $this->actingAs(userWithPermissions(['stats.view']));

    $statistics = Livewire::test('pages::admin.statistics')->get('statistics');

    expect($statistics['documents'])->toBe(2)
        ->and($statistics['newDocuments'])->toBe(1);
});

test('the costs page totals tokens and estimated cost per model and per user', function () {
    $alice = User::factory()->create(['name' => 'Alice Martin']);

    AiRequest::factory()->for($alice)->create([
        'model' => 'claude-sonnet-5-5', 'prompt_tokens' => 1000, 'completion_tokens' => 200, 'estimated_cost' => 0.010000,
    ]);
    AiRequest::factory()->for($alice)->create([
        'model' => 'claude-haiku-5-5', 'prompt_tokens' => 500, 'completion_tokens' => 100, 'estimated_cost' => 0.002500,
    ]);

    $this->actingAs(userWithPermissions(['costs.view']))
        ->get(route('admin.costs'))
        ->assertOk();

    $component = Livewire::test('pages::admin.costs');
    $totals = $component->get('totals');

    expect($totals['requests'])->toBe(2)
        ->and($totals['promptTokens'])->toBe(1500)
        ->and($totals['completionTokens'])->toBe(300)
        ->and($totals['cost'])->toEqualWithDelta(0.0125, 0.000001);

    $component
        ->assertSee('claude-sonnet-5-5')
        ->assertSee('claude-haiku-5-5')
        ->assertSee('Alice Martin')
        ->assertSee('$0.0125');
});

test('the costs page keeps the requests of deleted accounts in a separate line', function () {
    AiRequest::factory()->create(['user_id' => null, 'estimated_cost' => 0.5]);

    $this->actingAs(userWithPermissions(['costs.view']));

    Livewire::test('pages::admin.costs')
        ->assertSee('Deleted accounts')
        ->assertSee('$0.5000');
});

test('the costs page can be limited to a recent period', function () {
    AiRequest::factory()->create(['estimated_cost' => 1.0]);
    AiRequest::factory()->create(['estimated_cost' => 2.0, 'created_at' => now()->subDays(60)]);

    $this->actingAs(userWithPermissions(['costs.view']));

    $component = Livewire::test('pages::admin.costs')->set('period', '30');
    expect($component->get('totals')['cost'])->toEqualWithDelta(1.0, 0.000001);

    $component->set('period', 'all');
    expect($component->get('totals')['cost'])->toEqualWithDelta(3.0, 0.000001);
});
