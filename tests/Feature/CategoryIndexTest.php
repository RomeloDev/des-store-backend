<?php

use Database\Factories\CategoryFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('returns only top-level categories in alphabetical order', function (): void {
    CategoryFactory::new()->create(['name' => 'Bajaj', 'slug' => 'bajaj']);
    $appliances = CategoryFactory::new()->create(['name' => 'Appliances', 'slug' => 'appliances']);
    $airConditioning = CategoryFactory::new()->create([
        'name' => 'Air Conditioning',
        'slug' => 'air-conditioning',
        'parent_id' => $appliances->id,
    ]);
    CategoryFactory::new()->create([
        'name' => 'Window Type',
        'slug' => 'window-type',
        'parent_id' => $airConditioning->id,
    ]);

    $this->getJson('/api/v1/storefront/categories')
        ->assertOk()
        ->assertExactJson([
            'data' => [
                ['name' => 'Appliances', 'slug' => 'appliances'],
                ['name' => 'Bajaj', 'slug' => 'bajaj'],
            ],
        ]);
});

it('returns an empty list when there are no categories', function (): void {
    $this->getJson('/api/v1/storefront/categories')
        ->assertOk()
        ->assertExactJson(['data' => []]);
});
