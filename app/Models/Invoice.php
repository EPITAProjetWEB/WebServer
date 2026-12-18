<?php

namespace App\Models;

use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;

/**
 * The invoice of a purchase: a PDF (Factur-X, with the XML embedded) and the
 * standalone EN 16931 CII XML, both on the invoices disk.
 *
 * The buyer is snapshotted so the invoice stays valid after the user changes
 * or deletes their account. Amounts are in cents.
 *
 * @property int $id
 * @property int $purchase_id
 * @property string $number
 * @property Carbon $issued_at
 * @property int $subtotal
 * @property int $tax
 * @property int $total
 * @property string $tax_rate
 * @property string $currency
 * @property array{name: string, email: string, line1?: string|null, postcode?: string|null, city?: string|null, country?: string|null} $buyer
 * @property string $pdf_path
 * @property string $xml_path
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Purchase $purchase
 */
#[Fillable(['purchase_id', 'number', 'issued_at', 'subtotal', 'tax', 'total', 'tax_rate', 'currency', 'buyer', 'pdf_path', 'xml_path'])]
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'subtotal' => 'integer',
            'tax' => 'integer',
            'total' => 'integer',
            'tax_rate' => 'decimal:2',
            'buyer' => 'array',
        ];
    }

    /**
     * Get the purchase the invoice was issued for.
     *
     * @return BelongsTo<Purchase, $this>
     */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    /**
     * Format an amount in cents in the invoice currency.
     */
    public function formatAmount(int $cents): string
    {
        return (string) Number::currency($cents / 100, in: strtoupper($this->currency), locale: 'en');
    }
}
