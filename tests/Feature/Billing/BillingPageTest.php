<?php

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Purchase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('the billing page shows the requests left and the purchase history', function () {
    $user = billingCustomer();
    $user->forceFill(['free_ai_requests' => 3, 'ai_credits' => 50])->save();
    $invoice = Invoice::factory()
        ->for(Purchase::factory()->for($user)->state(['description' => 'Standard pack (50 AI credits)']))
        ->create();

    $this->actingAs($user)
        ->get(route('billing.edit'))
        ->assertOk()
        ->assertSeeInOrder([__('AI requests left'), '53'])
        ->assertSee('Standard pack (50 AI credits)')
        ->assertSee($invoice->number)
        ->assertSee(route('billing.invoices.download', [$invoice, 'pdf']))
        ->assertSee('data-test="subscribe-button"', false);
});

test('a subscriber sees unlimited requests and can cancel', function () {
    $this->actingAs(subscribedUser())
        ->get(route('billing.edit'))
        ->assertOk()
        ->assertSee(__('Unlimited'))
        ->assertSee(__('Active'))
        ->assertSee('data-test="cancel-subscription-button"', false)
        ->assertDontSee('data-test="subscribe-button"', false);
});

test('users without the billing permission cannot open the billing page', function () {
    $this->actingAs(userWithPermissions())
        ->get(route('billing.edit'))
        ->assertForbidden();
});

test('a guest is sent to the login page', function () {
    $this->get(route('billing.edit'))->assertRedirect(route('login'));
});

test('subscribing without a configured price shows an error instead of calling Stripe', function () {
    config(['billing.subscription.price_id' => null]);

    Livewire::actingAs(billingCustomer())
        ->test('pages::settings.billing')
        ->call('subscribe')
        ->assertNoRedirect();
});

test('buying an unknown pack is not found', function () {
    Livewire::actingAs(billingCustomer())
        ->test('pages::settings.billing')
        ->call('buyPack', 'mega')
        ->assertNotFound();
});

test('the owner downloads the invoice PDF and XML, and the download is logged', function (string $format, string $contentType) {
    Storage::fake('invoices');
    $user = billingCustomer();
    $invoice = Invoice::factory()->for(Purchase::factory()->for($user))->create();
    Storage::disk('invoices')->put($invoice->pdf_path, '%PDF-1.7');
    Storage::disk('invoices')->put($invoice->xml_path, '<?xml version="1.0"?><rsm:CrossIndustryInvoice/>');

    $this->actingAs($user)
        ->get(route('billing.invoices.download', [$invoice, $format]))
        ->assertOk()
        ->assertHeader('Content-Type', $contentType)
        ->assertDownload($invoice->number.'.'.$format);

    expect(AuditLog::query()->sole())
        ->action->toBe(AuditAction::InvoiceDownloaded)
        ->properties->toBe(['number' => $invoice->number, 'format' => $format]);
})->with([
    'pdf' => ['pdf', 'application/pdf'],
    'xml' => ['xml', 'application/xml'],
]);

test('another user cannot download the invoice', function () {
    $invoice = Invoice::factory()->create();

    $this->actingAs(billingCustomer())
        ->get(route('billing.invoices.download', [$invoice, 'pdf']))
        ->assertForbidden();
});

test('a user with billing.manage_all downloads any invoice', function () {
    Storage::fake('invoices');
    $invoice = Invoice::factory()->create();
    Storage::disk('invoices')->put($invoice->pdf_path, '%PDF-1.7');

    $this->actingAs(userWithPermissions(['billing.manage_all']))
        ->get(route('billing.invoices.download', [$invoice, 'pdf']))
        ->assertOk();
});

test('an unsupported invoice format is not found', function () {
    $user = billingCustomer();
    $invoice = Invoice::factory()->for(Purchase::factory()->for($user))->create();

    $this->actingAs($user)
        ->get('/billing/invoices/'.$invoice->id.'/docx')
        ->assertNotFound();
});
