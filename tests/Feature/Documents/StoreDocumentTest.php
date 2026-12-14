<?php

use App\Actions\Documents\StoreDocument;
use App\Exceptions\DocumentConversionException;
use App\Exceptions\UnextractableDocumentException;
use App\Exceptions\UnsupportedDocumentTypeException;
use App\Models\Document;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\Documents\DocxToPdfConverter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('documents');
});

/**
 * Wrap a fixture file in an upload.
 */
function fixtureUpload(string $fixture, string $clientName): UploadedFile
{
    return new UploadedFile(base_path("tests/Fixtures/documents/{$fixture}"), $clientName, null, null, true);
}

test('a text upload is stored with its hash, its owner and its extracted text', function () {
    $owner = User::factory()->create();

    $document = app(StoreDocument::class)->handle(
        $owner,
        UploadedFile::fake()->createWithContent('notes.txt', "Meeting notes\nSecond line"),
        'Notes',
        'Weekly meeting',
    );

    $file = $document->file;

    expect($document->owner->is($owner))->toBeTrue()
        ->and($document->title)->toBe('Notes')
        ->and($document->description)->toBe('Weekly meeting')
        ->and($document->original_name)->toBe('notes.txt')
        ->and($document->extracted_text)->toBe("Meeting notes\nSecond line")
        ->and($document->original_file_id)->toBeNull()
        ->and($file->mime_type)->toBe('text/plain')
        ->and($file->path)->toStartWith("{$owner->id}/")->toEndWith('.txt')
        ->and($file->hash)->toBe(hash('sha256', "Meeting notes\nSecond line"));

    Storage::disk('documents')->assertExists($file->path);
});

test('text in a legacy encoding is converted to UTF-8', function () {
    $document = app(StoreDocument::class)->handle(
        User::factory()->create(),
        UploadedFile::fake()->createWithContent('menu.txt', "Caf\xE9 cr\xE8me"),
        'Menu',
    );

    expect($document->extracted_text)->toBe('Café crème');
});

test('a text PDF is stored as is and its text is extracted', function () {
    $document = app(StoreDocument::class)->handle(User::factory()->create(), fixtureUpload('text.pdf', 'report.pdf'), 'Report');

    expect($document->extracted_text)->toBe('Quarterly report for EPITA')
        ->and($document->file->mime_type)->toBe('application/pdf')
        ->and($document->file->hash)->toBe(hash_file('sha256', base_path('tests/Fixtures/documents/text.pdf')))
        ->and($document->original_file_id)->toBeNull();
});

test('a DOCX upload is stored as a PDF and keeps its original file', function () {
    $docxPath = makeDocx(['Quarterly report for EPITA']);

    $this->mock(DocxToPdfConverter::class)
        ->shouldReceive('convert')
        ->once()
        ->andReturn(base_path('tests/Fixtures/documents/text.pdf'));

    $document = app(StoreDocument::class)->handle(
        User::factory()->create(),
        new UploadedFile($docxPath, 'report.docx', null, null, true),
        'Report',
    );

    expect($document->extracted_text)->toBe('Quarterly report for EPITA')
        ->and($document->original_name)->toBe('report.docx')
        ->and($document->file->mime_type)->toBe('application/pdf')
        ->and($document->file->path)->toEndWith('.pdf')
        ->and($document->originalFile?->mime_type)->toBe(StoreDocument::MIME_DOCX)
        ->and($document->originalFile?->path)->toEndWith('.original.docx')
        ->and($document->originalFile?->hash)->toBe(hash_file('sha256', $docxPath));

    Storage::disk('documents')->assertExists([$document->file->path, (string) $document->originalFile?->path]);
});

test('a PDF without machine-readable text is rejected and nothing is stored', function () {
    expect(fn () => app(StoreDocument::class)->handle(User::factory()->create(), fixtureUpload('without-text.pdf', 'scan.pdf'), 'Scan'))
        ->toThrow(UnextractableDocumentException::class);

    expect(Document::count())->toBe(0)
        ->and(StoredFile::count())->toBe(0)
        ->and(Storage::disk('documents')->allFiles())->toBeEmpty();
});

test('a failed DOCX conversion stores nothing', function () {
    $this->mock(DocxToPdfConverter::class)
        ->shouldReceive('convert')
        ->andThrow(new DocumentConversionException('LibreOffice crashed'));

    expect(fn () => app(StoreDocument::class)->handle(
        User::factory()->create(),
        new UploadedFile(makeDocx(['Hello']), 'hello.docx', null, null, true),
        'Hello',
    ))->toThrow(DocumentConversionException::class);

    expect(Document::count())->toBe(0)
        ->and(StoredFile::count())->toBe(0)
        ->and(Storage::disk('documents')->allFiles())->toBeEmpty();
});

test('files of an unsupported type are rejected', function () {
    expect(fn () => app(StoreDocument::class)->handle(User::factory()->create(), UploadedFile::fake()->image('photo.png'), 'Photo'))
        ->toThrow(UnsupportedDocumentTypeException::class);

    expect(Storage::disk('documents')->allFiles())->toBeEmpty();
});
