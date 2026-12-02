<?php

namespace Database\Factories;

use App\Models\CommissionInvoice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CommissionInvoice>
 */
class CommissionInvoiceFactory extends Factory
{
    protected $model = CommissionInvoice::class;

    public function definition(): array
    {
        $saleAmount = fake()->randomFloat(2, 100000, 500000);
        $percent = fake()->randomFloat(4, 1, 10);
        $commission = round($saleAmount * $percent / 100, 2);

        return [
            'commission_invoice_number' => 'DRAFT-'.strtoupper(fake()->unique()->bothify('??????')),
            'invoice_date' => now()->toDateString(),
            'vendor_name' => fake()->company(),
            'vendor_address' => fake()->address(),
            'vendor_gstin' => null,
            'vendor_state' => 'Gujarat',
            'vendor_state_code' => '24',
            'place_of_supply' => 'Gujarat',
            'place_of_supply_code' => '24',
            'tax_type' => 'cgst_sgst',
            'sale_amount' => $saleAmount,
            'commission_percent' => $percent,
            'commission_amount' => $commission,
            'subtotal' => $commission,
            'taxable_amount' => $commission,
            'cgst_amount' => round($commission * 0.09, 2),
            'sgst_amount' => round($commission * 0.09, 2),
            'igst_amount' => 0,
            'round_off' => 0,
            'grand_total' => round($commission * 1.18, 2),
            'status' => 'draft',
            'supply_type' => 'B2B',
        ];
    }
}
