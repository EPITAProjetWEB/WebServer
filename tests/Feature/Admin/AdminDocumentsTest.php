<?php

use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('a user without the permission cannot open the documents page', function () {
    $this->actingAs(User::factory()->create())->get(route('admin.documents'))->assertForbidden();
});

test('a user with documents.view can open the documents page', function () {
    $this->actingAs(userWithPermissions(['documents.view']))->get(route('admin.documents'))->assertOk();
});

test('the documents page lists the documents of every user and can search them', function () {
    $owner = User::factory()->create(['name' => 'Alice Martin']);
    Document::factory()->for($owner)->create(['title' => 'Refund procedure']);
    Document::factory()->create(['title' => 'Travel policy']);

    $this->actingAs(userWithPermissions(['documents.view']));

    Livewire::test('pages::admin.documents')
        ->assertSee('Refund procedure')
        ->assertSee('Travel policy')
        ->set('search', 'Refund')
        ->assertSee('Refund procedure')
        ->assertDontSee('Travel policy')
        ->set('search', 'Alice')
        ->assertSee('Refund procedure')
        ->assertDontSee('Travel policy');
});

test('an administrator can delete a document', function () {
    $document = Document::factory()->create();

    $this->actingAs(userWithPermissions(['documents.view', 'documents.manage']));

    Livewire::test('pages::admin.documents')
        ->call('confirmDeletion', $document->id)
        ->assertSet('documentIdToDelete', $document->id)
        ->call('deleteDocument')
        ->assertSet('documentIdToDelete', null);

    expect($document->fresh())->toBeNull();
});

test('a user who can only view documents cannot delete them', function () {
    $document = Document::factory()->create();

    $this->actingAs(userWithPermissions(['documents.view']));

    Livewire::test('pages::admin.documents')
        ->call('confirmDeletion', $document->id)
        ->assertForbidden();

    expect($document->fresh())->not->toBeNull();
});
