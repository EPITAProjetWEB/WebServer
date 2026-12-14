<?php

namespace App\Services\Documents;

use App\Exceptions\DocumentConversionException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * Converts DOCX files to PDF with LibreOffice running headless.
 */
class DocxToPdfConverter
{
    /**
     * Convert the DOCX file to a PDF written in the given working directory.
     *
     * The directory must exist and be dedicated to this conversion: it also
     * receives a private LibreOffice profile so concurrent conversions do not
     * fight over the user profile lock.
     *
     * @return string The absolute path of the generated PDF.
     *
     * @throws DocumentConversionException
     */
    public function convert(string $docxPath, string $workingDirectory): string
    {
        $sourcePath = $workingDirectory.'/source.docx';
        $pdfPath = $workingDirectory.'/source.pdf';

        if (! File::copy($docxPath, $sourcePath)) {
            throw new DocumentConversionException('The DOCX file could not be prepared for conversion.');
        }

        $result = Process::timeout((int) config('documents.conversion_timeout'))
            ->path($workingDirectory)
            ->run([
                (string) config('documents.libreoffice_binary'),
                '--headless',
                '--norestore',
                '-env:UserInstallation=file://'.$workingDirectory.'/profile',
                '--convert-to',
                'pdf',
                '--outdir',
                $workingDirectory,
                $sourcePath,
            ]);

        if ($result->failed()) {
            throw new DocumentConversionException('LibreOffice failed to convert the DOCX file: '.trim($result->errorOutput()));
        }

        if (! File::exists($pdfPath)) {
            throw new DocumentConversionException('LibreOffice did not produce a PDF file.');
        }

        return $pdfPath;
    }
}
