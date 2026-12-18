<?php

use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->prefix('admin')->name('admin.')->group(function () {
    Route::livewire('users', 'pages::admin.users')
        ->middleware('can:users.view')
        ->name('users');

    Route::livewire('users/{user}', 'pages::admin.user-edit')
        ->middleware('can:users.view')
        ->name('users.edit');

    Route::livewire('documents', 'pages::admin.documents')
        ->middleware('can:documents.manage_all')
        ->name('documents');

    Route::livewire('statistics', 'pages::admin.statistics')
        ->middleware('can:stats.view')
        ->name('statistics');

    Route::livewire('billing', 'pages::admin.billing')
        ->middleware('can:billing.view_all')
        ->name('billing');

    Route::livewire('costs', 'pages::admin.costs')
        ->middleware('can:costs.view')
        ->name('costs');
});
