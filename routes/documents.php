<?php

use App\Http\Controllers\DownloadOriginalDocumentController;
use App\Http\Controllers\ShowDocumentFileController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->prefix('documents')->name('documents.')->group(function () {
    Route::get('{document}/file', ShowDocumentFileController::class)->name('file');
    Route::get('{document}/original', DownloadOriginalDocumentController::class)->name('original');
});
