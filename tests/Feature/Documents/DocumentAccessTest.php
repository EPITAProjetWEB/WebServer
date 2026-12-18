<?php

use App\Actions\Documents\DeleteDocument;
use App\Actions\Documents\UpdateDocumentMetadata;
use App\Models\Document;
use App\Models\StoredFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('documents');
});

test('the owner gets the displayable file inline', function () {
    $owner = userWithPermissions(['documents.manage']);
    $document = Document::factory()->for($owner, 'owner')->create(['original_name' => 'notes.txt']);

    $response = $this->actingAs($owner)->get(route('documents.file', $document));

    $response->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($response->headers->get('Content-Disposition'))->toStartWith('inline;')->toContain('notes.txt')
        ->and($response->streamedContent())->toBe(Storage::disk('documents')->get($document->file->path));
});

test('the original endpoint downloads the uploaded DOCX of a converted document', function () {
    $owner = userWithPermissions(['documents.manage']);
    $document = Document::factory()->converted()->for($owner, 'owner')->create(['original_name' => 'report.docx']);

    $response = $this->actingAs($owner)->get(route('documents.original', $document));

    $response->assertOk()->assertDownload('report.docx');

    expect($response->streamedContent())->toBe(Storage::disk('documents')->get((string) $document->originalFile?->path));
});

test('document files are only served to users allowed to view the document', function (array $permissions, int $status) {
    $document = Document::factory()->for(userWithPermissions(['documents.manage']), 'owner')->create();

    $this->actingAs(userWithPermissions($permissions))->get(route('documents.file', $document))->assertStatus($status);
    $this->actingAs(userWithPermissions($permissions))->get(route('documents.original', $document))->assertStatus($status);
})->with([
    'another user with documents.manage' => [['documents.manage'], 403],
    'a user without permission' => [[], 403],
    'a user with documents.manage_all' => [['documents.manage_all'], 200],
]);

test('the owner loses access to their documents without documents.manage', function () {
    $owner = userWithPermissions();
    $document = Document::factory()->for($owner, 'owner')->create();

    $this->actingAs($owner)->get(route('documents.file', $document))->assertForbidden();
});

test('guests are redirected to the login page', function () {
    $this->get(route('documents.file', Document::factory()->create()))->assertRedirect(route('login'));
});

test('documents can be updated and deleted by their owner and by managers of all documents only', function () {
    $owner = userWithPermissions(['documents.manage']);
    $document = Document::factory()->for($owner, 'owner')->create();

    $otherUser = userWithPermissions(['documents.manage']);
    $manager = userWithPermissions(['documents.manage_all']);

    foreach (['update', 'delete'] as $ability) {
        expect($owner->can($ability, $document))->toBeTrue()
            ->and($manager->can($ability, $document))->toBeTrue()
            ->and($otherUser->can($ability, $document))->toBeFalse();
    }

    expect($owner->can('create', Document::class))->toBeTrue()
        ->and($manager->can('create', Document::class))->toBeFalse()
        ->and(userWithPermissions()->can('viewAny', Document::class))->toBeFalse();
});

test('users only see their own documents unless they manage all documents', function () {
    $owner = userWithPermissions(['documents.manage']);
    $ownDocument = Document::factory()->for($owner, 'owner')->create();
    $otherDocument = Document::factory()->create();

    expect(Document::query()->visibleTo($owner)->pluck('id')->all())->toBe([$ownDocument->id])
        ->and(Document::query()->visibleTo(userWithPermissions(['documents.manage_all']))->count())->toBe(2)
        ->and(Document::query()->visibleTo(userWithPermissions())->count())->toBe(0)
        ->and($otherDocument->exists)->toBeTrue();
});

test('the metadata of a document can be updated', function () {
    $document = Document::factory()->create();

    app(UpdateDocumentMetadata::class)->handle($document, 'New title', null);

    expect($document->fresh())
        ->title->toBe('New title')
        ->description->toBeNull();
});

test('deleting a document removes its rows and its files', function () {
    $document = Document::factory()->converted()->create();
    $paths = [$document->file->path, (string) $document->originalFile?->path];

    app(DeleteDocument::class)->handle($document);

    expect(Document::count())->toBe(0)
        ->and(StoredFile::count())->toBe(0);

    Storage::disk('documents')->assertMissing($paths);
});

test('deleting the owner deletes their documents', function () {
    $document = Document::factory()->create();

    $document->owner->delete();

    expect(Document::count())->toBe(0);
});
