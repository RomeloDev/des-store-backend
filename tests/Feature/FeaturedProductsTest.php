<?php

use Database\Factories\CategoryFactory;
use Database\Factories\ProductFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->appliances = CategoryFactory::new()->create([
        'name' => 'Appliances',
        'slug' => 'appliances',
    ]);
});

it('keeps each main category and its descendants in its own group', function (): void {
    $airConditioning = CategoryFactory::new()->create(['parent_id' => $this->appliances->id]);
    $windowType = CategoryFactory::new()->create(['slug' => 'window-type', 'parent_id' => $airConditioning->id]);
    $splitType = CategoryFactory::new()->create(['slug' => 'split-type', 'parent_id' => $airConditioning->id]);

    $direct = ProductFactory::new()->published()->create(['category_id' => $this->appliances->id]);
    $window = ProductFactory::new()->published()->create(['category_id' => $windowType->id]);
    $split = ProductFactory::new()->published()->create(['category_id' => $splitType->id]);
    $motorcycles = CategoryFactory::new()->create(['name' => 'Motorcycles', 'slug' => 'motorcycles']);
    $scooters = CategoryFactory::new()->create(['parent_id' => $motorcycles->id]);
    $scooter = ProductFactory::new()->published()->create(['category_id' => $scooters->id]);
    $empty = CategoryFactory::new()->create(['name' => 'Bajaj', 'slug' => 'bajaj']);
    ProductFactory::new()->create(['category_id' => $empty->id]);

    $this->getJson('/api/v1/storefront/featured-products')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.category', ['name' => 'Appliances', 'slug' => 'appliances'])
        ->assertJsonPath('data.0.products.*.products.id', [$split->id, $window->id, $direct->id])
        ->assertJsonPath('data.1.category', ['name' => 'Motorcycles', 'slug' => 'motorcycles'])
        ->assertJsonPath('data.1.products.*.products.id', [$scooter->id]);
});

it('orders featured products by newest creation date and breaks ties by descending id', function (): void {
    $products = ProductFactory::new()->published()->state(['category_id' => $this->appliances->id]);
    $newest = $products->create(['created_at' => '2026-01-03 00:00:00']);
    $firstTie = $products->create(['created_at' => '2026-01-02 00:00:00']);
    $secondTie = $products->create(['created_at' => '2026-01-02 00:00:00']);
    $oldest = $products->create(['created_at' => '2026-01-01 00:00:00']);

    $this->getJson('/api/v1/storefront/featured-products')
        ->assertOk()
        ->assertJsonPath('data.0.products.*.products.id', [$newest->id, $secondTie->id, $firstTie->id, $oldest->id]);
});

it('limits each featured group to its own four newest products', function (): void {
    $motorcycles = CategoryFactory::new()->create(['name' => 'Motorcycles', 'slug' => 'motorcycles']);
    $products = ProductFactory::new()->published()->count(5)->state(['created_at' => '2026-01-01 00:00:00']);
    $applianceCards = $products->create(['category_id' => $this->appliances->id]);
    $motorcycleCards = $products->create(['category_id' => $motorcycles->id]);

    $this->getJson('/api/v1/storefront/featured-products')
        ->assertOk()
        ->assertJsonCount(4, 'data.0.products')
        ->assertJsonPath('data.0.products.*.products.id', $applianceCards->reverse()->take(4)->pluck('id')->values()->all())
        ->assertJsonCount(4, 'data.1.products')
        ->assertJsonPath('data.1.products.*.products.id', $motorcycleCards->reverse()->take(4)->pluck('id')->values()->all());
});

it('shows other main categories even when Appliances is absent', function (): void {
    $this->appliances->delete();
    $motorcycles = CategoryFactory::new()->create(['name' => 'Motorcycles', 'slug' => 'motorcycles']);
    $product = ProductFactory::new()->published()->create(['category_id' => $motorcycles->id]);

    $this->getJson('/api/v1/storefront/featured-products')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.category.slug', 'motorcycles')
        ->assertJsonPath('data.0.products.*.products.id', [$product->id]);
});

it('excludes drafts even when they are newer than published products', function (): void {
    $products = ProductFactory::new()->state(['category_id' => $this->appliances->id]);
    $published = $products->published()->create(['created_at' => '2026-01-01 00:00:00']);
    $draft = $products->create(['created_at' => '2026-01-02 00:00:00']);

    $this->getJson('/api/v1/storefront/featured-products')
        ->assertOk()
        ->assertJsonPath('data.0.products.*.products.id', [$published->id])
        ->assertJsonMissing(['slug' => $draft->slug]);
});
