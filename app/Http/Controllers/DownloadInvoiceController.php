<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Models\Invoice;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DownloadInvoiceController extends Controller
{
    /**
     * Download the invoice as a Factur-X PDF or as its standalone EN 16931 XML.
     */
    public function __invoke(Invoice $invoice, string $format, AuditLogger $auditLogger): StreamedResponse
    {
        Gate::authorize('view', $invoice);

        $auditLogger->log(AuditAction::InvoiceDownloaded, $invoice, ['number' => $invoice->number, 'format' => $format]);

        [$path, $mimeType] = $format === 'xml'
            ? [$invoice->xml_path, 'application/xml']
            : [$invoice->pdf_path, 'application/pdf'];

        return Storage::disk(config('billing.invoices_disk'))->download($path, $invoice->number.'.'.$format, [
            'Content-Type' => $mimeType,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
