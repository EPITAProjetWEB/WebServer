<?php

use App\Models\Permission;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
 // ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * Create a user whose single profile grants the given permission codes.
 *
 * Permissions are reused by code, so the helper can be called several times in a test.
 *
 * @param  list<string>  $permissionCodes
 */
function userWithPermissions(array $permissionCodes = []): User
{
    $profile = Profile::factory()->create();

    foreach ($permissionCodes as $code) {
        $profile->permissions()->attach(Permission::query()->firstOrCreate(['code' => $code], ['description' => $code]));
    }

    $user = User::factory()->create();
    $user->profiles()->attach($profile);

    return $user;
}

/**
 * Create a Stripe customer (without calling Stripe) whose profile can use billing.
 */
function billingCustomer(): User
{
    $user = userWithPermissions(['billing.manage']);
    $user->forceFill(['stripe_id' => 'cus_'.Str::random(14)])->save();

    return $user;
}

/**
 * Create a billing customer with a local subscription row, as Cashier's webhooks would.
 *
 * @param  array<string, mixed>  $attributes
 */
function subscribedUser(array $attributes = []): User
{
    $user = billingCustomer();

    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_'.Str::random(14),
        'stripe_status' => 'active',
        'stripe_price' => 'price_test_unlimited',
        'quantity' => 1,
        ...$attributes,
    ]);

    return $user;
}

/**
 * Build a paid credit pack Checkout session, as Stripe sends it.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function paidPackSession(User $user, string $pack = 'starter', array $overrides = []): array
{
    return array_replace_recursive([
        'id' => 'cs_test_'.Str::random(24),
        'object' => 'checkout.session',
        'mode' => 'payment',
        'payment_status' => 'paid',
        'status' => 'complete',
        'customer' => $user->stripe_id,
        'amount_total' => config("billing.packs.{$pack}.price"),
        'currency' => 'eur',
        'created' => now()->getTimestamp(),
        'metadata' => ['pack' => $pack],
        'customer_details' => [
            'name' => 'Ada Lovelace',
            'email' => $user->email,
            'address' => ['line1' => '1 Rue de Rivoli', 'postal_code' => '75001', 'city' => 'Paris', 'country' => 'FR'],
        ],
    ], $overrides);
}

/**
 * Build a paid subscription Stripe invoice, as Stripe sends it.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function paidSubscriptionInvoice(User $user, array $overrides = []): array
{
    return array_replace_recursive([
        'id' => 'in_'.Str::random(24),
        'object' => 'invoice',
        'status' => 'paid',
        'customer' => $user->stripe_id,
        'customer_name' => $user->name,
        'customer_address' => ['line1' => '1 Rue de Rivoli', 'postal_code' => '75001', 'city' => 'Paris', 'country' => 'FR'],
        'amount_paid' => 999,
        'currency' => 'eur',
        'billing_reason' => 'subscription_create',
        'status_transitions' => ['paid_at' => now()->getTimestamp()],
        'parent' => ['subscription_details' => ['subscription' => 'sub_test_123', 'metadata' => []]],
        'lines' => ['data' => [['period' => ['start' => now()->getTimestamp(), 'end' => now()->addMonth()->getTimestamp()]]]],
        'metadata' => [],
    ], $overrides);
}

/**
 * Build a minimal DOCX file containing one paragraph per given line.
 *
 * @param  list<string>  $paragraphs
 */
function makeDocx(array $paragraphs): string
{
    $path = tempnam(sys_get_temp_dir(), 'docx');

    $body = implode('', array_map(
        fn (string $text): string => '<w:p><w:r><w:t>'.htmlspecialchars($text, ENT_XML1).'</w:t></w:r></w:p>',
        $paragraphs,
    ));

    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
    $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$body.'</w:body></w:document>');
    $zip->close();

    return $path;
}
