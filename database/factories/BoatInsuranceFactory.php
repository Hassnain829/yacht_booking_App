<?php

namespace Database\Factories;

use App\Models\Boat;
use App\Models\BoatInsurance;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BoatInsurance>
 */
class BoatInsuranceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'boat_id' => Boat::factory(),
            'insurance_type' => 'recreational',
            'status' => 'pending',
        ];
    }
}
