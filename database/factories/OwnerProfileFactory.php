<?php

namespace Database\Factories;

use App\Models\OwnerProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OwnerProfile>
 */
class OwnerProfileFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->owner(),
            'business_type' => 'individual',
        ];
    }
}
