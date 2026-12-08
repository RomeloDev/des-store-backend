<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'category_id' => CategoryFactory::new(),
            'brand_id' => BrandFactory::new(),
            'kind' => 'appliance',
            'sku' => fake()->unique()->bothify('SKU-####-??'),
            'slug' => fake()->unique()->slug(),
            'name' => fake()->words(3, true),
            'price_centavos' => 1082000,
            'status' => 'draft',
        ];
    }

    public function published(): static
    {
        return $this->state(['status' => 'published']);
    }
}
