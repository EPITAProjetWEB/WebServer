<?php

use App\Actions\Billing\GenerateInvoice;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('invoices are numbered sequentially within the year', function () {
    Storage::fake('invoices');
    $this->travelTo(now()->setDate(2026, 12, 18));
    $generateInvoice = app(GenerateInvoice::class);
    $user = User::factory()->create();

    $first = $generateInvoice->handle(Purchase::factory()->for($user)->create(), GenerateInvoice::buyerFrom($user));
    $second = $generateInvoice->handle(Purchase::factory()->for($user)->create(), GenerateInvoice::buyerFrom($user));

    expect($first->number)->toBe('INV-2026-000001')
        ->and($second->number)->toBe('INV-2026-000002');
});

test('the VAT-inclusive price is split into subtotal and VAT', function () {
    Storage::fake('invoices');
    $user = User::factory()->create();

    $invoice = app(GenerateInvoice::class)->handle(
        Purchase::factory()->for($user)->create(['amount' => 999]),
        GenerateInvoice::buyerFrom($user),
    );

    expect($invoice->only('subtotal', 'tax', 'total'))->toBe(['subtotal' => 833, 'tax' => 166, 'total' => 999]);
});

test('the electronic invoice is EN 16931 CII XML with the purchase, the parties and the totals', function () {
    Storage::fake('invoices');
    $user = User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);
    $purchase = Purchase::factory()->for($user)->create(['description' => 'Standard pack (50 AI credits)', 'amount' => 800]);

    $invoice = app(GenerateInvoice::class)->handle($purchase, GenerateInvoice::buyerFrom($user));

    $xml = new SimpleXMLElement(Storage::disk('invoices')->get($invoice->xml_path));
    $xml->registerXPathNamespace('rsm', 'urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100');
    $xml->registerXPathNamespace('ram', 'urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100');
    $value = fn (string $path): string => (string) ($xml->xpath($path)[0] ?? '');

    expect($value('//ram:GuidelineSpecifiedDocumentContextParameter/ram:ID'))->toBe('urn:cen.eu:en16931:2017')
        ->and($value('//rsm:ExchangedDocument/ram:ID'))->toBe($invoice->number)
        ->and($value('//ram:SpecifiedTradeProduct/ram:Name'))->toBe('Standard pack (50 AI credits)')
        ->and($value('//ram:BuyerTradeParty/ram:Name'))->toBe('Ada Lovelace')
        ->and($value('//ram:SellerTradeParty/ram:Name'))->toBe(config('billing.seller.name'))
        ->and($value('//ram:TaxBasisTotalAmount'))->toBe('6.67')
        ->and($value('//ram:TaxTotalAmount'))->toBe('1.33')
        ->and($value('//ram:GrandTotalAmount'))->toBe('8.00')
        ->and($value('//ram:DuePayableAmount'))->toBe('0.00');
});

test('the PDF is a Factur-X invoice embedding the XML', function () {
    Storage::fake('invoices');
    $user = User::factory()->create();

    $invoice = app(GenerateInvoice::class)->handle(Purchase::factory()->for($user)->create(), GenerateInvoice::buyerFrom($user));

    $pdf = Storage::disk('invoices')->get($invoice->pdf_path);

    expect($pdf)->toStartWith('%PDF-')
        ->toContain('factur-x.xml')
        ->and($invoice->pdf_path)->toBe(now()->year.'/'.$invoice->number.'.pdf');
});
