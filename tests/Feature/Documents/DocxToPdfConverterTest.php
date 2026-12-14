<?php

use App\Exceptions\DocumentConversionException;
use App\Services\Documents\DocxToPdfConverter;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->workingDirectory = sys_get_temp_dir().'/converter-test-'.Str::ulid();
    File::ensureDirectoryExists($this->workingDirectory);

    config(['documents.libreoffice_binary' => '/opt/libreoffice/soffice', 'documents.conversion_timeout' => 42]);
});

afterEach(function () {
    File::deleteDirectory($this->workingDirectory);
});

test('LibreOffice converts the DOCX headless into the working directory', function () {
    $directory = $this->workingDirectory;

    Process::fake(function () use ($directory) {
        File::put("{$directory}/source.pdf", '%PDF-1.4');

        return Process::result();
    });

    $pdfPath = app(DocxToPdfConverter::class)->convert(makeDocx(['Hello']), $directory);

    expect($pdfPath)->toBe("{$directory}/source.pdf");

    Process::assertRan(fn (PendingProcess $process): bool => $process->timeout === 42 && $process->command === [
        '/opt/libreoffice/soffice',
        '--headless',
        '--norestore',
        "-env:UserInstallation=file://{$directory}/profile",
        '--convert-to',
        'pdf',
        '--outdir',
        $directory,
        "{$directory}/source.docx",
    ]);
});

test('a failing LibreOffice run throws', function () {
    Process::fake(fn () => Process::result(errorOutput: 'source file could not be loaded', exitCode: 1));

    expect(fn () => app(DocxToPdfConverter::class)->convert(makeDocx(['Hello']), $this->workingDirectory))
        ->toThrow(DocumentConversionException::class, 'source file could not be loaded');
});

test('a run that produces no PDF throws', function () {
    Process::fake();

    expect(fn () => app(DocxToPdfConverter::class)->convert(makeDocx(['Hello']), $this->workingDirectory))
        ->toThrow(DocumentConversionException::class, 'did not produce a PDF');
});
