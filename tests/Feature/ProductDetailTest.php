<?php

use Database\Factories\BranchFactory;
use Database\Factories\BrandFactory;
use Database\Factories\CategoryFactory;
use Database\Factories\ProductFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('returns the public product detail contract', function (): void {
    $brand = BrandFactory::new()->create(['name' => 'Sharp', 'slug' => 'sharp']);
    $category = CategoryFactory::new()->create(['name' => 'Window Type', 'slug' => 'window-type']);
    $specifications = [
        [
            'title' => 'Technical specifications',
            'rows' => [['label' => 'Rated input', 'value' => '510 W']],
        ],
    ];

    $product = ProductFactory::new()->published()->create([
        'brand_id' => $brand->id,
        'category_id' => $category->id,
        'slug' => 'sharp-af-t522cm',
        'name' => 'Sharp Window Type AC',
        'sku' => 'AF-T522CM',
        'short_description' => '0.5 HP window air conditioner',
        'description' => 'Manual controls for small rooms.',
        'price_centavos' => 1082000,
        'specifications' => $specifications,
    ]);

    $this->getJson("/api/v1/storefront/products/{$product->slug}")
        ->assertOk()
        ->assertExactJson([
            'data' => [
                'slug' => 'sharp-af-t522cm',
                'name' => 'Sharp Window Type AC',
                'kind' => 'appliance',
                'sku' => 'AF-T522CM',
                'short_description' => '0.5 HP window air conditioner',
                'description' => 'Manual controls for small rooms.',
                'specifications' => $specifications,
                'price' => ['amount' => '10820.00', 'compare_at_amount' => null, 'on_sale' => false, 'currency' => 'PHP'],
                'brand' => ['name' => 'Sharp', 'slug' => 'sharp'],
                'category' => ['name' => 'Window Type', 'slug' => 'window-type'],
                'images' => [],
                'branch_inventory' => [],
            ],
        ]);
});

it('includes the kind for vehicles without branch stock', function (string $kind): void {
    $product = ProductFactory::new()->published()->create(['kind' => $kind]);

    $this->getJson("/api/v1/storefront/products/{$product->slug}")
        ->assertOk()
        ->assertJsonPath('data.kind', $kind)
        ->assertJsonPath('data.branch_inventory', []);
})->with(['motorcycle', 'bajaj', 'e_bike']);

it('returns 404 for unpublished products', function (string $status): void {
    $product = ProductFactory::new()->create(['status' => $status]);

    $this->getJson("/api/v1/storefront/products/{$product->slug}")->assertNotFound();
})->with(['draft', 'archived']);

it('returns 404 for missing products and malformed slugs', function (string $slug): void {
    $this->getJson("/api/v1/storefront/products/{$slug}")->assertNotFound();
})->with(['missing-product', 'malformed_slug']);

it('returns only the requested product images in gallery order', function (): void {
    $product = ProductFactory::new()->published()->create();
    $otherProduct = ProductFactory::new()->published()->create();

    DB::table('product_images')->insert([
        ['product_id' => $product->id, 'path' => 'detail.jpg', 'alt_text' => null, 'sort_order' => 1],
        ['product_id' => $product->id, 'path' => 'front.jpg', 'alt_text' => 'Front view', 'sort_order' => 0],
        ['product_id' => $product->id, 'path' => 'side.jpg', 'alt_text' => 'Side view', 'sort_order' => 0],
        ['product_id' => $otherProduct->id, 'path' => 'other.jpg', 'alt_text' => null, 'sort_order' => 0],
    ]);

    $response = $this->getJson("/api/v1/storefront/products/{$product->slug}")->assertOk();

    expect($response->json('data.images'))->toBe([
        ['path' => 'front.jpg', 'alt_text' => 'Front view'],
        ['path' => 'side.jpg', 'alt_text' => 'Side view'],
        ['path' => 'detail.jpg', 'alt_text' => null],
    ]);
});

it('distinguishes zero inventory from unknown availability and hides inactive branches', function (): void {
    $product = ProductFactory::new()->published()->create();
    $cebu = BranchFactory::new()->create(['name' => 'Cebu Branch', 'slug' => 'cebu']);
    $bohol = BranchFactory::new()->create(['name' => 'Bohol Branch', 'slug' => 'bohol']);
    $inactive = BranchFactory::new()->inactive()->create(['slug' => 'inactive']);
    BranchFactory::new()->create(['slug' => 'unknown-stock']);

    DB::table('branch_inventory')->insert([
        ['product_id' => $product->id, 'branch_id' => $cebu->id, 'quantity' => 24],
        ['product_id' => $product->id, 'branch_id' => $bohol->id, 'quantity' => 0],
        ['product_id' => $product->id, 'branch_id' => $inactive->id, 'quantity' => 8],
    ]);

    $response = $this->getJson("/api/v1/storefront/products/{$product->slug}")
        ->assertOk()
        ->assertJsonCount(2, 'data.branch_inventory');

    $inventory = collect($response->json('data.branch_inventory'))->keyBy('branch.slug');

    expect($inventory->get('cebu'))->toBe([
        'branch' => ['name' => 'Cebu Branch', 'slug' => 'cebu'],
        'quantity' => 24,
        'availability' => 'in_stock',
    ])->and($inventory->get('bohol'))->toBe([
        'branch' => ['name' => 'Bohol Branch', 'slug' => 'bohol'],
        'quantity' => 0,
        'availability' => 'out_of_stock',
    ]);
});
