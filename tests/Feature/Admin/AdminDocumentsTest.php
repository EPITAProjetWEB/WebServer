<?php

use App\Models\Document;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(fn () => Storage::fake('documents'));

test('a user without the permission cannot open the documents page', function () {
    $this->actingAs(User::factory()->create())->get(route('admin.documents'))->assertForbidden();
});

test('a user who only manages their own documents cannot open the admin documents page', function () {
    $this->actingAs(userWithPermissions(['documents.manage']))->get(route('admin.documents'))->assertForbidden();
});

test('a user with documents.manage_all can open the documents page', function () {
    $this->actingAs(userWithPermissions(['documents.manage_all']))->get(route('admin.documents'))->assertOk();
});

test('the documents page lists the documents of every user and can search them', function () {
    $owner = User::factory()->create(['name' => 'Alice Martin']);
    Document::factory()->for($owner, 'owner')->create(['title' => 'Refund procedure']);
    Document::factory()->create(['title' => 'Travel policy']);

    $this->actingAs(userWithPermissions(['documents.manage_all']));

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

test('an administrator can delete a document and its stored files', function () {
    $document = Document::factory()->create();
    $fileId = $document->file_id;

    $this->actingAs(userWithPermissions(['documents.manage_all']));

    Livewire::test('pages::admin.documents')
        ->call('confirmDeletion', $document->id)
        ->assertSet('documentIdToDelete', $document->id)
        ->call('deleteDocument')
        ->assertSet('documentIdToDelete', null);

    expect($document->fresh())->toBeNull()
        ->and(StoredFile::query()->whereKey($fileId)->exists())->toBeFalse();
});
