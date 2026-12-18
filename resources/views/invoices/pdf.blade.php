@php
    /** @var \App\Models\Invoice $invoice */
    /** @var array{name: string, address: string, postcode: string, city: string, country: string, siren: string, vat_id: string, email: string} $seller */
    $buyer = $invoice->buyer;
    $purchase = $invoice->purchase;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ __('Invoice') }} {{ $invoice->number }}</title>
    <style>
        @page { margin: 40px 48px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #18181b; }
        h1 { font-size: 22px; margin: 0 0 4px; }
        .muted { color: #71717a; }
        .parties { width: 100%; margin: 32px 0; }
        .parties td { vertical-align: top; width: 50%; }
        .label { font-size: 9px; text-transform: uppercase; letter-spacing: 1px; color: #71717a; margin-bottom: 4px; }
        table.lines { width: 100%; border-collapse: collapse; margin-top: 16px; }
        table.lines th { text-align: left; border-bottom: 1px solid #d4d4d8; padding: 6px 4px; font-size: 10px; color: #52525b; }
        table.lines td { border-bottom: 1px solid #f4f4f5; padding: 8px 4px; }
        .right { text-align: right; }
        table.totals { width: 45%; margin-left: 55%; margin-top: 16px; border-collapse: collapse; }
        table.totals td { padding: 4px; }
        table.totals tr.grand td { border-top: 1px solid #18181b; font-weight: bold; font-size: 13px; }
        .paid { margin-top: 24px; padding: 8px 12px; background: #ecfdf5; color: #065f46; border-radius: 4px; }
        footer { position: fixed; bottom: 0; left: 0; right: 0; font-size: 9px; color: #71717a; text-align: center; }
    </style>
</head>
<body>
    <table style="width: 100%">
        <tr>
            <td>
                <h1>{{ __('Invoice') }}</h1>
                <div class="muted">{{ $invoice->number }}</div>
            </td>
            <td class="right">
                <div>{{ __('Issued on :date', ['date' => $invoice->issued_at->format('F j, Y')]) }}</div>
                <div class="muted">{{ __('Paid on :date', ['date' => $purchase->paid_at->format('F j, Y')]) }}</div>
            </td>
        </tr>
    </table>

    <table class="parties">
        <tr>
            <td>
                <div class="label">{{ __('Seller') }}</div>
                <strong>{{ $seller['name'] }}</strong><br>
                {{ $seller['address'] }}<br>
                {{ $seller['postcode'] }} {{ $seller['city'] }}, {{ $seller['country'] }}<br>
                {{ __('SIREN') }}: {{ $seller['siren'] }}<br>
                {{ __('VAT ID') }}: {{ $seller['vat_id'] }}<br>
                {{ $seller['email'] }}
            </td>
            <td>
                <div class="label">{{ __('Billed to') }}</div>
                <strong>{{ $buyer['name'] }}</strong><br>
                @if (! empty($buyer['line1']))
                    {{ $buyer['line1'] }}<br>
                @endif
                @if (! empty($buyer['postcode']) || ! empty($buyer['city']))
                    {{ $buyer['postcode'] ?? '' }} {{ $buyer['city'] ?? '' }}@if (! empty($buyer['country'])), {{ $buyer['country'] }}@endif<br>
                @elseif (! empty($buyer['country']))
                    {{ $buyer['country'] }}<br>
                @endif
                {{ $buyer['email'] }}
            </td>
        </tr>
    </table>

    <table class="lines">
        <thead>
            <tr>
                <th>{{ __('Description') }}</th>
                <th class="right">{{ __('Qty') }}</th>
                <th class="right">{{ __('Unit price (excl. VAT)') }}</th>
                <th class="right">{{ __('VAT') }}</th>
                <th class="right">{{ __('Amount (excl. VAT)') }}</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>{{ $purchase->description }}</td>
                <td class="right">1</td>
                <td class="right">{{ $invoice->formatAmount($invoice->subtotal) }}</td>
                <td class="right">{{ rtrim(rtrim($invoice->tax_rate, '0'), '.') }}%</td>
                <td class="right">{{ $invoice->formatAmount($invoice->subtotal) }}</td>
            </tr>
        </tbody>
    </table>

    <table class="totals">
        <tr>
            <td>{{ __('Subtotal (excl. VAT)') }}</td>
            <td class="right">{{ $invoice->formatAmount($invoice->subtotal) }}</td>
        </tr>
        <tr>
            <td>{{ __('VAT :rate%', ['rate' => rtrim(rtrim($invoice->tax_rate, '0'), '.')]) }}</td>
            <td class="right">{{ $invoice->formatAmount($invoice->tax) }}</td>
        </tr>
        <tr class="grand">
            <td>{{ __('Total (incl. VAT)') }}</td>
            <td class="right">{{ $invoice->formatAmount($invoice->total) }}</td>
        </tr>
        <tr>
            <td>{{ __('Amount due') }}</td>
            <td class="right">{{ $invoice->formatAmount(0) }}</td>
        </tr>
    </table>

    <div class="paid">
        {{ __('Paid in full by card via Stripe on :date. Nothing remains due.', ['date' => $purchase->paid_at->format('F j, Y')]) }}
    </div>

    <footer>
        {{ $seller['name'] }} · {{ __('SIREN') }} {{ $seller['siren'] }} · {{ __('VAT ID') }} {{ $seller['vat_id'] }}
        · {{ __('This PDF is a Factur-X invoice: the EN 16931 XML is embedded in it.') }}
    </footer>
</body>
</html>
