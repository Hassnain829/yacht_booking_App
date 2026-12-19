<?php

namespace Database\Factories;

use App\Models\GalleryPhoto;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GalleryPhoto>
 */
class GalleryPhotoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'image_path' => 'images/site/skyline-night.webp',
            'alt' => fake()->sentence(6),
            'caption' => fake()->words(2, true),
            'is_active' => true,
            'sort' => 0,
        ];
    }
}
