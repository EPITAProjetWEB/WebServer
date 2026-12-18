<?php

use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'can:logs.view'])->prefix('logs')->name('logs.')->group(function () {
    Route::livewire('/', 'pages::logs.index')->name('index');
    Route::livewire('{auditLog}', 'pages::logs.show')->name('show');
});
