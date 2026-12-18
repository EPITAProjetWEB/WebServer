<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Laravel\Cashier\Cashier;
use Stripe\Exception\ExceptionInterface as StripeException;
use Stripe\Exception\InvalidRequestException;

#[Signature('billing:setup-stripe')]
#[Description('Create the subscription product, its monthly price and the complimentary coupon in the Stripe sandbox')]
class SetupStripeBilling extends Command
{
    /**
     * The lookup key that identifies the monthly price, so running the command again reuses it.
     */
    protected const string LOOKUP_KEY = 'ai_unlimited_monthly';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $secret = (string) config('cashier.secret');

        if (! str_starts_with($secret, 'sk_test_') && ! str_starts_with($secret, 'rk_test_')) {
            $this->components->error('Set STRIPE_SECRET to a test (sandbox) secret key first.');

            return self::FAILURE;
        }

        try {
            $price = Cashier::stripe()->prices->all(['lookup_keys' => [self::LOOKUP_KEY], 'limit' => 1])->data[0] ?? null;

            if ($price === null) {
                $product = Cashier::stripe()->products->create([
                    'name' => config('billing.subscription.name'),
                    'description' => 'Unlimited AI requests',
                ]);

                $price = Cashier::stripe()->prices->create([
                    'product' => $product->id,
                    'currency' => config('cashier.currency'),
                    'unit_amount' => config('billing.subscription.price'),
                    'recurring' => ['interval' => 'month'],
                    'lookup_key' => self::LOOKUP_KEY,
                ]);

                $this->components->info('Created the subscription product and its monthly price.');
            } else {
                $this->components->info('The monthly price already exists.');
            }

            $this->ensureComplimentaryCoupon();
        } catch (StripeException $exception) {
            $this->components->error('Stripe error: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->line('Add this line to your .env file:');
        $this->newLine();
        $this->line('STRIPE_SUBSCRIPTION_PRICE='.$price->id);

        return self::SUCCESS;
    }

    /**
     * Create the 100% coupon used to grant complimentary subscriptions, unless it exists.
     */
    protected function ensureComplimentaryCoupon(): void
    {
        $couponId = config('billing.subscription.complimentary_coupon');

        try {
            Cashier::stripe()->coupons->retrieve($couponId);

            $this->components->info('The complimentary coupon already exists.');
        } catch (InvalidRequestException) {
            Cashier::stripe()->coupons->create([
                'id' => $couponId,
                'name' => 'Complimentary '.config('billing.subscription.name'),
                'percent_off' => 100,
                'duration' => 'forever',
            ]);

            $this->components->info('Created the complimentary coupon '.$couponId.'.');
        }
    }
}
