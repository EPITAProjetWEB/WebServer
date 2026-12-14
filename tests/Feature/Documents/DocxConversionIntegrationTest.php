<?php

use App\Actions\Documents\StoreDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\ExecutableFinder;

uses(RefreshDatabase::class);

test('a DOCX is converted to a text PDF by LibreOffice', function () {
    $binary = (string) config('documents.libreoffice_binary');

    if (! is_executable($binary) && (new ExecutableFinder)->find($binary) === null) {
        $this->markTestSkipped("LibreOffice [{$binary}] is not installed; set LIBREOFFICE_BINARY to run this test. It always runs in CI.");
    }

    Storage::fake('documents');

    $document = app(StoreDocument::class)->handle(
        User::factory()->create(),
        new UploadedFile(makeDocx(['Quarterly report for EPITA', 'Second paragraph']), 'report.docx', null, null, true),
        'Report',
    );

    expect($document->file->mime_type)->toBe('application/pdf')
        ->and(Storage::disk('documents')->get($document->file->path))->toStartWith('%PDF-')
        ->and($document->extracted_text)->toContain('Quarterly report for EPITA')->toContain('Second paragraph');
})->group('libreoffice');
