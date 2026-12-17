<?php

namespace Database\Factories;

use App\Models\Review;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Review>
 */
class ReviewFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->firstName().' '.fake()->randomLetter().'.',
            'trip' => fake()->randomElement(['Birthday', 'Sunset Cruise', 'Corporate Outing', 'Proposal']),
            'rating' => 5,
            'quote' => fake()->sentence(18),
            'is_active' => true,
            'sort' => 0,
        ];
    }

    public function hidden(): static
    {
        return $this->state(['is_active' => false]);
    }
}
