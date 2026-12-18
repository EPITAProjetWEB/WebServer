<?php

use App\Http\Controllers\BillingCheckoutSuccessController;
use App\Http\Controllers\DownloadInvoiceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::middleware('can:billing.manage')->group(function () {
        Route::livewire('settings/billing', 'pages::settings.billing')->name('billing.edit');
        Route::get('billing/checkout/success', BillingCheckoutSuccessController::class)->name('billing.checkout.success');
    });

    Route::get('billing/invoices/{invoice}/{format}', DownloadInvoiceController::class)
        ->whereIn('format', ['pdf', 'xml'])
        ->name('billing.invoices.download');
});
