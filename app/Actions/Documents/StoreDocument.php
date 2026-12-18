<?php

namespace App\Actions\Documents;

use App\Enums\AuditAction;
use App\Exceptions\DocumentConversionException;
use App\Exceptions\UnextractableDocumentException;
use App\Exceptions\UnsupportedDocumentTypeException;
use App\Models\Document;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Documents\DocxToPdfConverter;
use App\Services\Documents\TextExtractor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Stores an uploaded document: converts DOCX to PDF, extracts the text, writes
 * the files to the server and records their hashes.
 */
class StoreDocument
{
    public const string MIME_DOCX = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    public function __construct(
        protected DocxToPdfConverter $converter,
        protected TextExtractor $extractor,
        protected AuditLogger $auditLogger,
    ) {}

    /**
     * Get the validation rules of an upload, for the forms that call this action.
     *
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:'.config('documents.max_upload_kb'), 'mimes:txt,pdf,docx'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Store the upload as a new document owned by the user.
     *
     * Nothing is persisted when the conversion or the text extraction fails.
     *
     * @throws UnsupportedDocumentTypeException
     * @throws DocumentConversionException
     * @throws UnextractableDocumentException
     */
    public function handle(User $owner, UploadedFile $upload, string $title, ?string $description = null): Document
    {
        $uploadMimeType = $this->detectMimeType($upload);
        $uploadPath = (string) $upload->getRealPath();

        $workingDirectory = sys_get_temp_dir().'/document-'.Str::ulid();
        File::ensureDirectoryExists($workingDirectory);

        /** @var list<string> $writtenPaths */
        $writtenPaths = [];

        try {
            $isConverted = $uploadMimeType === self::MIME_DOCX;

            $displayablePath = $isConverted ? $this->converter->convert($uploadPath, $workingDirectory) : $uploadPath;
            $displayableMimeType = $isConverted ? TextExtractor::MIME_PDF : $uploadMimeType;

            $extractedText = $this->extractor->extract($displayablePath, $displayableMimeType);

            $basePath = $owner->id.'/'.Str::ulid();
            $extension = $displayableMimeType === TextExtractor::MIME_PDF ? 'pdf' : 'txt';

            $displayableFile = $this->write($displayablePath, "{$basePath}.{$extension}", $displayableMimeType, $writtenPaths);
            $originalFile = $isConverted
                ? $this->write($uploadPath, "{$basePath}.original.docx", self::MIME_DOCX, $writtenPaths)
                : null;

            $document = DB::transaction(fn (): Document => Document::query()->create([
                'user_id' => $owner->id,
                'file_id' => StoredFile::query()->create($displayableFile)->id,
                'original_file_id' => $originalFile === null ? null : StoredFile::query()->create($originalFile)->id,
                'title' => $title,
                'description' => $description,
                'original_name' => $upload->getClientOriginalName(),
                'extracted_text' => $extractedText,
            ]));

            $this->auditLogger->log(AuditAction::DocumentUploaded, $document, [
                'original_name' => $document->original_name,
                'mime_type' => $uploadMimeType,
                'size' => $upload->getSize(),
            ], $owner);

            return $document;
        } catch (Throwable $exception) {
            Storage::disk($this->disk())->delete($writtenPaths);

            throw $exception;
        } finally {
            File::deleteDirectory($workingDirectory);
        }
    }

    /**
     * Detect the MIME type of the upload from its contents.
     *
     * Some systems report DOCX files as generic ZIP archives, so the client
     * extension is only trusted to tell a DOCX apart from another archive.
     *
     * @throws UnsupportedDocumentTypeException
     */
    protected function detectMimeType(UploadedFile $upload): string
    {
        $mimeType = (string) $upload->getMimeType();

        return match (true) {
            in_array($mimeType, [TextExtractor::MIME_TEXT, TextExtractor::MIME_PDF, self::MIME_DOCX], true) => $mimeType,
            in_array($mimeType, ['application/zip', 'application/octet-stream'], true)
                && strtolower($upload->getClientOriginalExtension()) === 'docx' => self::MIME_DOCX,
            default => throw new UnsupportedDocumentTypeException('Only TXT, PDF and DOCX documents are supported.'),
        };
    }

    /**
     * Write the file to the documents disk and describe the stored copy.
     *
     * The hash is computed from the stored bytes, not from the source.
     *
     * @param  list<string>  $writtenPaths
     * @return array{disk: string, path: string, hash: string, size: int, mime_type: string}
     */
    protected function write(string $sourcePath, string $path, string $mimeType, array &$writtenPaths): array
    {
        $disk = Storage::disk($this->disk());

        $stream = fopen($sourcePath, 'rb');

        if ($stream === false) {
            throw new DocumentConversionException("The file [{$sourcePath}] could not be read.");
        }

        try {
            $disk->writeStream($path, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        $writtenPaths[] = $path;

        return [
            'disk' => $this->disk(),
            'path' => $path,
            'hash' => (string) hash_file('sha256', $disk->path($path)),
            'size' => $disk->size($path),
            'mime_type' => $mimeType,
        ];
    }

    /**
     * Get the name of the disk documents are stored on.
     */
    protected function disk(): string
    {
        return (string) config('documents.disk');
    }
}
