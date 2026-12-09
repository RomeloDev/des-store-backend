<?php

use Database\Factories\CategoryFactory;
use Database\Factories\ProductFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('returns the name and slug of published products in the requested category only', function (): void {
    $parent = CategoryFactory::new()->create(['slug' => 'air-conditioning']);
    $windowType = CategoryFactory::new()->create(['slug' => 'window-type', 'parent_id' => $parent->id]);
    $splitType = CategoryFactory::new()->create(['slug' => 'split-type', 'parent_id' => $parent->id]);

    ProductFactory::new()->published()->create([
        'category_id' => $windowType->id,
        'name' => 'Sharp Window Type AC',
        'slug' => 'sharp-af-t522cm',
    ]);
    ProductFactory::new()->published()->create([
        'category_id' => $windowType->id,
        'name' => 'Panasonic Window Type AC',
        'slug' => 'panasonic-cw-n620jph',
    ]);
    ProductFactory::new()->published()->create(['category_id' => $splitType->id]);

    $response = $this->getJson('/api/v1/storefront/categories/window-type/products')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    expect(collect($response->json('data'))->sortBy('slug')->values()->all())->toBe([
        ['name' => 'Panasonic Window Type AC', 'slug' => 'panasonic-cw-n620jph'],
        ['name' => 'Sharp Window Type AC', 'slug' => 'sharp-af-t522cm'],
    ]);
});

it('excludes draft and archived products from the category list', function (): void {
    $category = CategoryFactory::new()->create(['slug' => 'window-type']);
    $product = ProductFactory::new()->published()->create(['category_id' => $category->id]);
    ProductFactory::new()->create(['category_id' => $category->id, 'status' => 'draft']);
    ProductFactory::new()->create(['category_id' => $category->id, 'status' => 'archived']);

    $this->getJson('/api/v1/storefront/categories/window-type/products')
        ->assertOk()
        ->assertExactJson(['data' => [['name' => $product->name, 'slug' => $product->slug]]]);
});

it('returns an empty list for an existing category without products', function (): void {
    CategoryFactory::new()->create(['slug' => 'kitchen-appliances']);

    $this->getJson('/api/v1/storefront/categories/kitchen-appliances/products')
        ->assertOk()
        ->assertExactJson(['data' => []]);
});

it('returns 404 for an unknown category slug', function (): void {
    $this->getJson('/api/v1/storefront/categories/missing-category/products')
        ->assertNotFound();
});
