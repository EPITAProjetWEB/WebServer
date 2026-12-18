<?php

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\Document;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('documents');
});

test('uploading a document is logged', function () {
    $owner = userWithPermissions(['documents.manage']);

    Livewire::actingAs($owner)
        ->test('pages::documents.index')
        ->set('file', UploadedFile::fake()->createWithContent('minutes.txt', 'Minutes of the meeting'))
        ->call('saveDocument')
        ->assertHasNoErrors();

    expect(AuditLog::query()->sole())
        ->action->toBe(AuditAction::DocumentUploaded)
        ->user_id->toBe($owner->id)
        ->subject_id->toBe($owner->documents()->sole()->id)
        ->properties->toMatchArray(['original_name' => 'minutes.txt', 'mime_type' => 'text/plain']);
});

test('updating a document logs the changed fields only, and nothing when unchanged', function () {
    $owner = userWithPermissions(['documents.manage']);
    $document = Document::factory()->for($owner, 'owner')->create(['title' => 'Draft', 'description' => 'Same']);

    Livewire::actingAs($owner)->test('pages::documents.show', ['document' => $document])
        ->call('updateMetadata')
        ->set('title', 'Final')
        ->call('updateMetadata');

    expect(AuditLog::query()->sole())
        ->action->toBe(AuditAction::DocumentUpdated)
        ->subject_label->toBe('Final')
        ->properties->toBe(['title' => ['old' => 'Draft', 'new' => 'Final']]);
});

test('deleting a document is logged with its title, after it is gone', function () {
    $owner = userWithPermissions(['documents.manage']);
    $document = Document::factory()->for($owner, 'owner')->create(['title' => 'Old report']);

    Livewire::actingAs($owner)->test('pages::documents.show', ['document' => $document])->call('deleteDocument');

    $this->assertModelMissing($document);
    expect(AuditLog::query()->sole())
        ->action->toBe(AuditAction::DocumentDeleted)
        ->subject_id->toBe($document->id)
        ->subject_label->toBe('Old report');
});

test('downloading a document is logged', function () {
    $owner = userWithPermissions(['documents.manage']);
    $document = Document::factory()->for($owner, 'owner')->create();

    $this->actingAs($owner)->get(route('documents.original', $document))->assertOk();

    expect(AuditLog::query()->sole())
        ->action->toBe(AuditAction::DocumentDownloaded)
        ->user_id->toBe($owner->id)
        ->subject_id->toBe($document->id);
});

test('a document is logged as corrupted once, when the corruption is first detected', function () {
    $owner = userWithPermissions(['documents.manage']);
    $document = Document::factory()->for($owner, 'owner')->create();
    Storage::disk('documents')->append($document->file->path, 'tampered');

    $this->actingAs($owner)->get(route('documents.original', $document))->assertStatus(409);
    $this->actingAs($owner)->get(route('documents.original', $document))->assertStatus(409);

    expect(AuditLog::query()->sole())
        ->action->toBe(AuditAction::DocumentCorrupted)
        ->subject_id->toBe($document->id);
});
