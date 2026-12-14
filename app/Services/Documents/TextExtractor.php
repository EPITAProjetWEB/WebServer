<?php

namespace App\Services\Documents;

use App\Exceptions\UnextractableDocumentException;
use App\Exceptions\UnsupportedDocumentTypeException;
use Smalot\PdfParser\Parser;
use Throwable;

/**
 * Extracts the text of displayable documents (plain text and text PDFs).
 *
 * Scanned PDFs are not supported: there is no OCR.
 */
class TextExtractor
{
    public const string MIME_TEXT = 'text/plain';

    public const string MIME_PDF = 'application/pdf';

    /**
     * Extract the text of the file, normalised to UTF-8.
     *
     * @throws UnextractableDocumentException
     * @throws UnsupportedDocumentTypeException
     */
    public function extract(string $path, string $mimeType): string
    {
        $text = match ($mimeType) {
            self::MIME_TEXT => $this->extractFromText($path),
            self::MIME_PDF => $this->extractFromPdf($path),
            default => throw new UnsupportedDocumentTypeException("Text cannot be extracted from [{$mimeType}] files."),
        };

        $text = trim(mb_scrub(str_replace("\0", '', $text), 'UTF-8'));

        if ($text === '') {
            throw new UnextractableDocumentException($mimeType === self::MIME_PDF
                ? 'The PDF contains no machine-readable text (scanned PDFs are not supported).'
                : 'The document is empty.');
        }

        return $text;
    }

    /**
     * Read a plain text file and convert it to UTF-8.
     */
    protected function extractFromText(string $path): string
    {
        $contents = (string) file_get_contents($path);
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? $contents;

        $encoding = mb_detect_encoding($contents, ['UTF-8', 'Windows-1252', 'ISO-8859-1'], true) ?: 'UTF-8';

        return (string) mb_convert_encoding($contents, 'UTF-8', $encoding);
    }

    /**
     * Extract the text layer of a PDF.
     *
     * @throws UnextractableDocumentException
     */
    protected function extractFromPdf(string $path): string
    {
        try {
            return (new Parser)->parseFile($path)->getText();
        } catch (Throwable $exception) {
            throw new UnextractableDocumentException('The PDF could not be read.', previous: $exception);
        }
    }
}
