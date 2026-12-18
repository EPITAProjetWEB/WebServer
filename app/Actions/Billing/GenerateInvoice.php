<?php

namespace App\Actions\Billing;

use App\Enums\AuditAction;
use App\Models\Invoice;
use App\Models\Purchase;
use App\Models\User;
use App\Services\AuditLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use horstoeko\zugferd\codelists\ZugferdInvoiceType;
use horstoeko\zugferd\codelists\ZugferdPaymentMeans;
use horstoeko\zugferd\codelists\ZugferdUnitCodes;
use horstoeko\zugferd\codelists\ZugferdVatCategoryCodes;
use horstoeko\zugferd\codelists\ZugferdVatTypeCodes;
use horstoeko\zugferd\ZugferdDocumentBuilder;
use horstoeko\zugferd\ZugferdDocumentPdfBuilder;
use horstoeko\zugferd\ZugferdProfiles;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Issues the invoice of a paid purchase.
 *
 * Writes two files: the electronic invoice as EN 16931 (Factur-X / CII) XML,
 * and a PDF/A-3 that shows it and embeds the same XML (Factur-X). Prices
 * are VAT included and split with the configured VAT rate.
 */
class GenerateInvoice
{
    public function __construct(protected AuditLogger $auditLogger) {}

    /**
     * Issue the invoice with the next sequential number.
     *
     * @param  array{name: string, email: string, line1?: string|null, postcode?: string|null, city?: string|null, country?: string|null}  $buyer
     */
    public function handle(Purchase $purchase, array $buyer): Invoice
    {
        $written = [];

        try {
            $invoice = DB::transaction(function () use ($purchase, $buyer, &$written): Invoice {
                $issuedAt = now();
                $taxRate = (float) config('billing.vat_rate');
                $subtotal = (int) round($purchase->amount / (1 + $taxRate / 100));

                $invoice = new Invoice([
                    'number' => $this->nextNumber($issuedAt->year),
                    'issued_at' => $issuedAt,
                    'subtotal' => $subtotal,
                    'tax' => $purchase->amount - $subtotal,
                    'total' => $purchase->amount,
                    'tax_rate' => $taxRate,
                    'currency' => $purchase->currency,
                    'buyer' => $buyer,
                ]);
                $invoice->purchase()->associate($purchase);

                $invoice->xml_path = $issuedAt->year.'/'.$invoice->number.'.xml';
                $invoice->pdf_path = $issuedAt->year.'/'.$invoice->number.'.pdf';

                $document = $this->buildElectronicInvoice($invoice);

                $this->disk()->put($invoice->xml_path, $document->getContent());
                $written[] = $invoice->xml_path;

                $this->disk()->put($invoice->pdf_path, $this->renderPdf($invoice, $document));
                $written[] = $invoice->pdf_path;

                $invoice->save();

                return $invoice;
            });
        } catch (Throwable $exception) {
            $this->disk()->delete($written);

            throw $exception;
        }

        $this->auditLogger->log(AuditAction::InvoiceGenerated, $invoice, [
            'number' => $invoice->number,
            'total' => $invoice->total,
            'currency' => $invoice->currency,
        ], user: $purchase->user);

        return $invoice;
    }

    /**
     * Build the buyer snapshot from the user and the Stripe address, when Stripe collected one.
     *
     * @param  array<string, mixed>|null  $address
     * @return array{name: string, email: string, line1: string|null, postcode: string|null, city: string|null, country: string|null}
     */
    public static function buyerFrom(User $user, ?array $address = null, ?string $name = null): array
    {
        return [
            'name' => $name ?: $user->name,
            'email' => $user->email,
            'line1' => $address['line1'] ?? null,
            'postcode' => $address['postal_code'] ?? null,
            'city' => $address['city'] ?? null,
            'country' => $address['country'] ?? null,
        ];
    }

    /**
     * Get the next number of the year, e.g. INV-2026-000042.
     *
     * The unique index on the number rejects a concurrent duplicate.
     */
    protected function nextNumber(int $year): string
    {
        $prefix = config('billing.invoice_prefix').'-'.$year.'-';

        $last = Invoice::query()
            ->where('number', 'like', $prefix.'%')
            ->lockForUpdate()
            ->max('number');

        $sequence = $last === null ? 1 : ((int) substr($last, strlen($prefix))) + 1;

        return $prefix.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Build the EN 16931 (Factur-X / ZUGFeRD) electronic invoice.
     *
     * The purchase is already paid by card, so the whole amount is prepaid
     * and nothing remains due.
     */
    protected function buildElectronicInvoice(Invoice $invoice): ZugferdDocumentBuilder
    {
        $seller = config('billing.seller');
        $buyer = $invoice->buyer;
        $purchase = $invoice->purchase;
        $taxRate = (float) $invoice->tax_rate;
        $subtotal = $invoice->subtotal / 100;
        $tax = $invoice->tax / 100;
        $total = $invoice->total / 100;

        return ZugferdDocumentBuilder::createNew(ZugferdProfiles::PROFILE_EN16931)
            ->setDocumentInformation($invoice->number, ZugferdInvoiceType::INVOICE, $invoice->issued_at, strtoupper($invoice->currency))
            ->setDocumentSupplyChainEvent($purchase->paid_at)
            ->setDocumentSeller($seller['name'])
            ->addDocumentSellerTaxRegistration('VA', $seller['vat_id'])
            ->setDocumentSellerLegalOrganisation($seller['siren'], '0002', $seller['name'])
            ->setDocumentSellerAddress($seller['address'], null, null, $seller['postcode'], $seller['city'], $seller['country'])
            ->setDocumentSellerCommunication('EM', $seller['email'])
            ->setDocumentBuyer($buyer['name'])
            ->setDocumentBuyerAddress($buyer['line1'] ?? null, null, null, $buyer['postcode'] ?? null, $buyer['city'] ?? null, $buyer['country'] ?? $seller['country'])
            ->setDocumentBuyerCommunication('EM', $buyer['email'])
            ->addDocumentPaymentMean(ZugferdPaymentMeans::UNTDID_4461_48, __('Card payment via Stripe'))
            ->addDocumentPaymentTerm(__('Paid by card on :date.', ['date' => $purchase->paid_at->toDateString()]))
            ->addDocumentTax(ZugferdVatCategoryCodes::STAN_RATE, ZugferdVatTypeCodes::VALUE_ADDED_TAX, $subtotal, $tax, $taxRate)
            ->setDocumentSummation($total, 0.0, $subtotal, 0.0, 0.0, $subtotal, $tax, null, $total)
            ->addNewPosition('1')
            ->setDocumentPositionProductDetails($purchase->description)
            ->setDocumentPositionNetPrice($subtotal)
            ->setDocumentPositionQuantity(1, ZugferdUnitCodes::REC20_ONE)
            ->addDocumentPositionTax(ZugferdVatCategoryCodes::STAN_RATE, ZugferdVatTypeCodes::VALUE_ADDED_TAX, $taxRate)
            ->setDocumentPositionLineSummation($subtotal);
    }

    /**
     * Render the readable invoice and embed the XML in it (PDF/A-3, Factur-X).
     */
    protected function renderPdf(Invoice $invoice, ZugferdDocumentBuilder $document): string
    {
        $pdf = Pdf::loadView('invoices.pdf', [
            'invoice' => $invoice,
            'seller' => config('billing.seller'),
        ])->output();

        return ZugferdDocumentPdfBuilder::fromPdfString($document, $pdf)
            ->generateDocument()
            ->downloadString();
    }

    /**
     * Get the disk the invoice files are written to.
     */
    protected function disk(): Filesystem
    {
        return Storage::disk(config('billing.invoices_disk'));
    }
}
