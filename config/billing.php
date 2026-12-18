<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Free Tier
    |--------------------------------------------------------------------------
    |
    | The number of AI requests every new account gets for free, once.
    |
    */

    'free_ai_requests' => 10,

    /*
    |--------------------------------------------------------------------------
    | Credit Packs
    |--------------------------------------------------------------------------
    |
    | One-off purchases, keyed by a stable code stored in Stripe metadata.
    | One credit pays for one AI request; credits never expire. Prices are in
    | cents, VAT included.
    |
    */

    'packs' => [
        'starter' => ['name' => 'Starter pack', 'credits' => 10, 'price' => 200],
        'standard' => ['name' => 'Standard pack', 'credits' => 50, 'price' => 800],
        'pro' => ['name' => 'Pro pack', 'credits' => 200, 'price' => 2500],
    ],

    /*
    |--------------------------------------------------------------------------
    | Subscription
    |--------------------------------------------------------------------------
    |
    | A monthly subscription giving unlimited AI requests while it is active.
    | The Stripe price is created by `php artisan billing:setup-stripe`, with
    | the 100% coupon that administrators use to grant it for free.
    |
    */

    'subscription' => [
        'name' => 'AI Unlimited',
        'type' => 'default',
        'price_id' => env('STRIPE_SUBSCRIPTION_PRICE'),
        'price' => 999,
        'complimentary_coupon' => env('STRIPE_COMPLIMENTARY_COUPON', 'ai_unlimited_complimentary'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Invoices
    |--------------------------------------------------------------------------
    |
    | Prices are VAT included; invoices split them with this standard rate.
    | Generated PDF and Factur-X XML files are written to the given disk.
    |
    */

    'vat_rate' => 20.0,

    'invoices_disk' => env('INVOICES_DISK', 'invoices'),

    'invoice_prefix' => 'INV',

    'seller' => [
        'name' => env('BILLING_SELLER_NAME', 'EPITA Projet WEB'),
        'address' => env('BILLING_SELLER_ADDRESS', '14-16 Rue Voltaire'),
        'postcode' => env('BILLING_SELLER_POSTCODE', '94270'),
        'city' => env('BILLING_SELLER_CITY', 'Le Kremlin-Bicêtre'),
        'country' => env('BILLING_SELLER_COUNTRY', 'FR'),
        'siren' => env('BILLING_SELLER_SIREN', '000000000'),
        'vat_id' => env('BILLING_SELLER_VAT_ID', 'FR00000000000'),
        'email' => env('BILLING_SELLER_EMAIL', 'billing@example.com'),
    ],

];
