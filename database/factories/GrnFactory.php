<?php

namespace Database\Factories;

use App\Models\Grn;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Grn>
 */
class GrnFactory extends Factory
{
    protected $model = Grn::class;

    public function definition(): array
    {
        return [
            'grn_number' => 'DRAFT-'.strtoupper(fake()->unique()->bothify('??????')),
            'grn_date' => now()->toDateString(),
            'subtotal' => 0,
            'status' => 'draft',
        ];
    }
}
