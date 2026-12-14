<?php

use App\Http\Controllers\DownloadOriginalDocumentController;
use App\Http\Controllers\ShowDocumentFileController;
use App\Models\Document;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->prefix('documents')->name('documents.')->group(function () {
    Route::livewire('/', 'pages::documents.index')->middleware('can:viewAny,'.Document::class)->name('index');
    Route::livewire('{document}', 'pages::documents.show')->middleware('can:view,document')->name('show');
    Route::get('{document}/file', ShowDocumentFileController::class)->name('file');
    Route::get('{document}/original', DownloadOriginalDocumentController::class)->name('original');
});
