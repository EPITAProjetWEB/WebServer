<?php

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('documents');
});

test('an entry records the authenticated user, the subject and the request', function () {
    $user = User::factory()->create(['name' => 'Ada', 'email' => 'ada@example.com']);
    $document = Document::factory()->create(['title' => 'Budget 2026']);
    $this->actingAs($user);

    $log = app(AuditLogger::class)->log(AuditAction::DocumentDownloaded, $document, ['original_name' => 'budget.pdf']);

    expect($log->fresh())
        ->user_id->toBe($user->id)
        ->user_name->toBe('Ada')
        ->user_email->toBe('ada@example.com')
        ->action->toBe(AuditAction::DocumentDownloaded)
        ->subject_type->toBe(Document::class)
        ->subject_id->toBe($document->id)
        ->subject_label->toBe('Budget 2026')
        ->properties->toBe(['original_name' => 'budget.pdf'])
        ->ip_address->toBe('127.0.0.1')
        ->user_agent->toBe('Symfony');
});

test('an entry without a user is a system entry', function () {
    $log = app(AuditLogger::class)->log(AuditAction::DocumentCorrupted);

    expect($log->fresh())
        ->user_id->toBeNull()
        ->user_name->toBeNull()
        ->user_email->toBeNull()
        ->subject_type->toBeNull()
        ->properties->toBeNull();
});

test('an entry keeps its user snapshot after the user is deleted', function () {
    $user = User::factory()->create(['name' => 'Ada', 'email' => 'ada@example.com']);
    $log = app(AuditLogger::class)->log(AuditAction::UserLoggedIn, user: $user);

    $user->delete();

    expect($log->fresh())
        ->user_id->toBeNull()
        ->user_name->toBe('Ada')
        ->user_email->toBe('ada@example.com')
        ->hasDeletedUser()->toBeTrue();
});

test('entries cannot be modified or deleted', function () {
    $log = AuditLog::factory()->create();

    expect(fn () => $log->update(['subject_label' => 'changed']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class);

    $this->assertModelExists($log);
});
