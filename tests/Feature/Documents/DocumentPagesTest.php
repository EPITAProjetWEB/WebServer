<?php

use App\Models\Document;
use App\Models\StoredFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('documents');
});

test('the documents pages require a document permission', function () {
    $document = Document::factory()->create();

    $this->actingAs(userWithPermissions())->get(route('documents.index'))->assertForbidden();
    $this->actingAs(userWithPermissions())->get(route('documents.show', $document))->assertForbidden();
    $this->actingAs(userWithPermissions(['documents.manage']))->get(route('documents.show', $document))->assertForbidden();
});

test('the list shows the user\'s own documents only', function () {
    $owner = userWithPermissions(['documents.manage']);
    Document::factory()->for($owner, 'owner')->create(['title' => 'My report']);
    Document::factory()->create(['title' => 'Someone else\'s report']);

    $this->actingAs($owner)->get(route('documents.index'))
        ->assertOk()
        ->assertSee('My report')
        ->assertDontSee('Someone else&#039;s report', false);
});

test('managers of all documents see every document with its owner', function () {
    $document = Document::factory()->create(['title' => 'Someone else\'s report']);

    Livewire::actingAs(userWithPermissions(['documents.manage_all']))
        ->test('pages::documents.index')
        ->assertSee($document->title)
        ->assertSee($document->owner->name);
});

test('the list can be searched by title and flags corrupted documents', function () {
    $owner = userWithPermissions(['documents.manage']);
    Document::factory()->for($owner, 'owner')->create(['title' => 'Budget 2026']);
    Document::factory()->for($owner, 'owner')->create([
        'title' => 'Broken notes',
        'file_id' => StoredFile::factory()->state(['is_corrupted' => true]),
    ]);

    Livewire::actingAs($owner)
        ->test('pages::documents.index')
        ->assertSee('Corrupted')
        ->set('search', 'budget')
        ->assertSee('Budget 2026')
        ->assertDontSee('Broken notes');
});

test('a document can be uploaded from the list', function () {
    $owner = userWithPermissions(['documents.manage']);

    Livewire::actingAs($owner)
        ->test('pages::documents.index')
        ->set('file', UploadedFile::fake()->createWithContent('minutes.txt', 'Minutes of the meeting'))
        ->assertSet('title', 'minutes')
        ->set('description', 'Monday')
        ->call('saveDocument')
        ->assertHasNoErrors()
        ->assertSet('file', null)
        ->assertSee('minutes');

    expect($owner->documents()->sole())
        ->title->toBe('minutes')
        ->description->toBe('Monday')
        ->extracted_text->toBe('Minutes of the meeting');
});

test('upload errors are shown on the file field', function (Closure $file, string $message) {
    Livewire::actingAs(userWithPermissions(['documents.manage']))
        ->test('pages::documents.index')
        ->set('file', $file())
        ->set('title', 'Upload')
        ->call('saveDocument')
        ->assertHasErrors('file')
        ->assertSee($message);

    expect(Document::count())->toBe(0);
})->with([
    'unsupported type' => [fn () => UploadedFile::fake()->image('photo.png'), 'must be a file of type'],
    'PDF without text' => [
        fn () => UploadedFile::fake()->createWithContent('scan.pdf', (string) file_get_contents(base_path('tests/Fixtures/documents/without-text.pdf'))),
        'no machine-readable text',
    ],
]);

test('users who manage all documents but not their own cannot upload', function () {
    Livewire::actingAs(userWithPermissions(['documents.manage_all']))
        ->test('pages::documents.index')
        ->set('file', UploadedFile::fake()->createWithContent('notes.txt', 'Notes'))
        ->set('title', 'Notes')
        ->call('saveDocument')
        ->assertForbidden();
});

test('a PDF document is embedded and a text document is displayed inline', function () {
    $owner = userWithPermissions(['documents.manage']);
    $pdf = Document::factory()->for($owner, 'owner')->create([
        'file_id' => StoredFile::factory()->state(['mime_type' => 'application/pdf']),
    ]);
    $text = Document::factory()->for($owner, 'owner')->create(['extracted_text' => 'Plain text body']);

    $this->actingAs($owner)->get(route('documents.show', $pdf))
        ->assertOk()
        ->assertSee('src="'.route('documents.file', $pdf).'"', false);

    $this->actingAs($owner)->get(route('documents.show', $text))
        ->assertOk()
        ->assertSee('Plain text body')
        ->assertDontSee('data-test="document-viewer"', false);
});

test('a corrupted document is not displayed', function () {
    $owner = userWithPermissions(['documents.manage']);
    $document = Document::factory()->for($owner, 'owner')->create(['extracted_text' => 'Secret body']);

    Storage::disk('documents')->append($document->file->path, 'tampered');

    $this->actingAs($owner)->get(route('documents.show', $document))
        ->assertOk()
        ->assertSee('This document has been corrupted')
        ->assertDontSee('Secret body')
        ->assertDontSee(route('documents.original', $document));
});

test('the metadata of a document can be edited from its page', function () {
    $owner = userWithPermissions(['documents.manage']);
    $document = Document::factory()->for($owner, 'owner')->create();

    Livewire::actingAs($owner)
        ->test('pages::documents.show', ['document' => $document])
        ->set('title', '')
        ->call('updateMetadata')
        ->assertHasErrors(['title' => 'required'])
        ->set('title', 'Renamed')
        ->set('description', '')
        ->call('updateMetadata')
        ->assertHasNoErrors();

    expect($document->fresh())
        ->title->toBe('Renamed')
        ->description->toBeNull();
});

test('a document can be deleted from its page', function () {
    $owner = userWithPermissions(['documents.manage']);
    $document = Document::factory()->for($owner, 'owner')->create();

    Livewire::actingAs($owner)
        ->test('pages::documents.show', ['document' => $document])
        ->call('deleteDocument')
        ->assertRedirect(route('documents.index'));

    expect(Document::count())->toBe(0);
});

test('the sidebar links to the documents only for users with a document permission', function () {
    $this->actingAs(userWithPermissions(['documents.manage']))->get(route('dashboard'))->assertSee(route('documents.index'));
    $this->actingAs(userWithPermissions())->get(route('dashboard'))->assertDontSee(route('documents.index'));
});

test('reopening the upload form clears the previous attempt', function () {
    Livewire::actingAs(userWithPermissions(['documents.manage']))
        ->test('pages::documents.index')
        ->set('title', 'Draft')
        ->call('saveDocument')
        ->assertHasErrors('file')
        ->call('resetUploadForm')
        ->assertHasNoErrors()
        ->assertSet('title', '')
        ->assertSet('file', null);
});
