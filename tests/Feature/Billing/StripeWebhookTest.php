<?php

use App\Enums\AiCreditMovementType;
use App\Enums\AuditAction;
use App\Enums\PurchaseType;
use App\Models\AuditLog;
use App\Models\Purchase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * Post a Stripe event to Cashier's webhook endpoint (signature checks are off without a secret).
 *
 * @param  array<string, mixed>  $object
 */
function postStripeEvent(string $type, array $object): void
{
    test()->postJson(route('cashier.webhook'), [
        'id' => 'evt_test',
        'type' => $type,
        'data' => ['object' => $object],
    ])->assertOk();
}

test('a paid credit pack checkout adds the credits, records the purchase and issues the invoice', function () {
    Storage::fake('invoices');
    $user = billingCustomer();
    $session = paidPackSession($user, 'standard');

    postStripeEvent('checkout.session.completed', $session);

    $purchase = Purchase::query()->sole();

    expect($user->refresh()->ai_credits)->toBe(50)
        ->and($purchase)
        ->user_id->toBe($user->id)
        ->type->toBe(PurchaseType::CreditPack)
        ->credits->toBe(50)
        ->amount->toBe(800)
        ->stripe_reference->toBe($session['id'])
        ->and($purchase->invoice)->not->toBeNull()
        ->and($purchase->invoice->buyer)->toMatchArray(['name' => 'Ada Lovelace', 'city' => 'Paris', 'country' => 'FR'])
        ->and($user->aiCreditMovements()->sole()->only('type', 'credits_delta', 'purchase_id'))
        ->toBe(['type' => AiCreditMovementType::Purchase, 'credits_delta' => 50, 'purchase_id' => $purchase->id]);

    expect(AuditLog::query()->pluck('action')->all())
        ->toEqualCanonicalizing([AuditAction::InvoiceGenerated, AuditAction::CreditsPurchased]);
});

test('a checkout session delivered twice is fulfilled only once', function () {
    Storage::fake('invoices');
    $user = billingCustomer();
    $session = paidPackSession($user);

    postStripeEvent('checkout.session.completed', $session);
    postStripeEvent('checkout.session.completed', $session);

    expect($user->refresh()->ai_credits)->toBe(10)
        ->and(Purchase::query()->count())->toBe(1);
});

test('checkout sessions that are not a paid credit pack of a known customer are ignored', function (array $overrides) {
    Storage::fake('invoices');
    $user = billingCustomer();

    postStripeEvent('checkout.session.completed', paidPackSession($user, overrides: $overrides));

    expect(Purchase::query()->exists())->toBeFalse()
        ->and($user->refresh()->ai_credits)->toBe(0);
})->with([
    'unpaid' => [['payment_status' => 'unpaid']],
    'subscription checkout' => [['mode' => 'subscription']],
    'unknown pack' => [['metadata' => ['pack' => 'mega']]],
    'unknown customer' => [['customer' => 'cus_unknown']],
]);

test('a paid subscription invoice is recorded with its invoice and logged as a new subscription', function () {
    Storage::fake('invoices');
    $user = billingCustomer();
    $stripeInvoice = paidSubscriptionInvoice($user);

    postStripeEvent('invoice.payment_succeeded', $stripeInvoice);

    expect(Purchase::query()->sole())
        ->user_id->toBe($user->id)
        ->type->toBe(PurchaseType::Subscription)
        ->credits->toBeNull()
        ->amount->toBe(999)
        ->stripe_reference->toBe($stripeInvoice['id'])
        ->description->toStartWith('AI Unlimited subscription (')
        ->invoice->not->toBeNull();

    expect(AuditLog::query()->where('action', AuditAction::SubscriptionStarted)->sole()->properties)
        ->toMatchArray(['amount' => 999, 'stripe_subscription' => 'sub_test_123']);
});

test('a renewal is logged as such, and credits are never added for a subscription', function () {
    Storage::fake('invoices');
    $user = billingCustomer();

    postStripeEvent('invoice.payment_succeeded', paidSubscriptionInvoice($user, ['billing_reason' => 'subscription_cycle']));

    expect(AuditLog::query()->where('action', AuditAction::SubscriptionRenewed)->exists())->toBeTrue()
        ->and($user->refresh()->ai_credits)->toBe(0);
});

test('invoices that are not a paid subscription period are ignored', function (array $overrides) {
    Storage::fake('invoices');
    $user = billingCustomer();
    $stripeInvoice = paidSubscriptionInvoice($user, $overrides);

    if ($overrides === ['parent' => null]) {
        $stripeInvoice['parent'] = null;
    }

    postStripeEvent('invoice.payment_succeeded', $stripeInvoice);

    expect(Purchase::query()->exists())->toBeFalse();
})->with([
    'not a subscription' => [['parent' => null]],
    'free period' => [['amount_paid' => 0]],
    'unknown customer' => [['customer' => 'cus_unknown']],
]);
