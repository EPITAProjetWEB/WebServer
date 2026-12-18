<?php

use App\Jobs\VerifyDocumentsIntegrity;
use App\Models\Document;
use App\Models\StoredFile;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('documents');
});

test('a tampered or missing file is flagged and cannot be served', function (Closure $breakFile) {
    $owner = userWithPermissions(['documents.manage']);
    $document = Document::factory()->for($owner, 'owner')->create();

    $breakFile($document->file);

    $this->actingAs($owner)->get(route('documents.file', $document))->assertStatus(409);
    $this->actingAs($owner)->get(route('documents.original', $document))->assertStatus(409);

    expect($document->fresh()?->isCorrupted())->toBeTrue()
        ->and(Document::query()->visibleTo($owner)->count())->toBe(1);
})->with([
    'tampered' => [fn (StoredFile $file) => Storage::disk('documents')->append($file->path, 'tampered')],
    'missing' => [fn (StoredFile $file) => Storage::disk('documents')->delete($file->path)],
]);

test('a converted document is not served when its original DOCX is corrupted', function () {
    $owner = userWithPermissions(['documents.manage']);
    $document = Document::factory()->converted()->for($owner, 'owner')->create();

    Storage::disk('documents')->put((string) $document->originalFile?->path, 'replaced');

    $this->actingAs($owner)->get(route('documents.file', $document))->assertStatus(409);

    expect($document->fresh()?->isCorrupted())->toBeTrue();
});

test('the integrity job flags changed files, keeps intact ones and clears restored ones', function () {
    $intact = StoredFile::factory()->create();
    $tampered = StoredFile::factory()->create();
    $missing = StoredFile::factory()->create();
    $restored = StoredFile::factory()->create(['is_corrupted' => true]);

    Storage::disk('documents')->put($tampered->path, 'tampered');
    Storage::disk('documents')->delete($missing->path);

    dispatch_sync(new VerifyDocumentsIntegrity);

    expect($intact->fresh()?->is_corrupted)->toBeFalse()
        ->and($tampered->fresh()?->is_corrupted)->toBeTrue()
        ->and($missing->fresh()?->is_corrupted)->toBeTrue()
        ->and($restored->fresh()?->is_corrupted)->toBeFalse()
        ->and(StoredFile::query()->whereNull('integrity_checked_at')->count())->toBe(0);
});

test('the integrity job is scheduled every hour', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event): bool => $event->description === VerifyDocumentsIntegrity::class);

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 * * * *');
});
