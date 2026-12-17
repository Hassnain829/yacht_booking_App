<?php

namespace Database\Factories;

use App\Models\Faq;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Faq>
 */
class FaqFactory extends Factory
{
    public function definition(): array
    {
        return [
            'question' => rtrim(fake()->sentence(6), '.').'?',
            'answer' => fake()->sentence(20),
            'on_home' => true,
            'on_contact' => false,
            'is_active' => true,
            'sort' => 0,
        ];
    }

    public function hidden(): static
    {
        return $this->state(['is_active' => false]);
    }
}
