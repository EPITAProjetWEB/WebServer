<?php

namespace Database\Factories;

use App\Models\Invoice;
use App\Models\Purchase;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    /**
     * Define the model's default state: the invoice of a 2 € purchase.
     *
     * Files are not written; tests that read them put content on a fake disk.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $number = 'INV-'.now()->year.'-'.str_pad((string) fake()->unique()->numberBetween(1, 999999), 6, '0', STR_PAD_LEFT);

        return [
            'purchase_id' => Purchase::factory(),
            'number' => $number,
            'issued_at' => now(),
            'subtotal' => 167,
            'tax' => 33,
            'total' => 200,
            'tax_rate' => 20,
            'currency' => 'eur',
            'buyer' => ['name' => fake()->name(), 'email' => fake()->safeEmail()],
            'pdf_path' => now()->year.'/'.$number.'.pdf',
            'xml_path' => now()->year.'/'.$number.'.xml',
        ];
    }
}
