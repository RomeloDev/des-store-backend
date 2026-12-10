<?php

namespace Database\Factories;

use App\Models\HomepageSlide;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HomepageSlide>
 */
class HomepageSlideFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'slot' => 'wide',
            'title' => fake()->words(3, true),
            'image_path' => 'homepage/sample.webp',
            'link_url' => '/categories/air-conditioning',
        ];
    }

    public function published(): static
    {
        return $this->state(['is_published' => true]);
    }
}
