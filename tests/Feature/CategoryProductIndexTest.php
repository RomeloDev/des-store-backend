<?php

use App\Models\Product;
use Database\Factories\BrandFactory;
use Database\Factories\CategoryFactory;
use Database\Factories\ProductFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('returns public cards for published products in the requested category only', function (): void {
    $parent = CategoryFactory::new()->create(['slug' => 'air-conditioning']);
    $windowType = CategoryFactory::new()->create(['slug' => 'window-type', 'parent_id' => $parent->id]);
    $splitType = CategoryFactory::new()->create(['slug' => 'split-type', 'parent_id' => $parent->id]);
    $brand = BrandFactory::new()->create(['name' => 'Sharp', 'slug' => 'sharp']);

    $first = ProductFactory::new()->published()->create([
        'category_id' => $windowType->id,
        'brand_id' => $brand->id,
        'name' => 'Sharp Compact Window AC',
        'slug' => 'sharp-compact-window-ac',
    ]);
    $second = ProductFactory::new()->published()->create([
        'category_id' => $windowType->id,
        'brand_id' => $brand->id,
        'name' => 'Sharp Standard Window AC',
        'slug' => 'sharp-standard-window-ac',
    ]);
    ProductFactory::new()->published()->create(['category_id' => $splitType->id]);

    DB::table('product_images')->insert([
        ['product_id' => $first->id, 'path' => 'side.jpg', 'alt_text' => 'Side view', 'sort_order' => 1],
        ['product_id' => $first->id, 'path' => 'front.jpg', 'alt_text' => 'Front view', 'sort_order' => 0],
    ]);

    $response = $this->getJson('/api/v1/storefront/categories/window-type/products')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 2);

    $expectedCard = fn (Product $product, ?array $image): array => [
        'brand' => ['id' => $brand->id, 'name' => 'Sharp', 'slug' => 'sharp'],
        'products' => [
            'id' => $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'price' => [
                'amount' => '10820.00',
                'compare_at_amount' => null,
                'on_sale' => false,
                'currency' => 'PHP',
            ],
        ],
        'image' => $image,
    ];

    expect($response->json('data'))->toEqual([
        $expectedCard($first, ['path' => 'front.jpg', 'alt_text' => 'Front view']),
        $expectedCard($second, null),
    ]);
});

it('excludes draft and archived products from the category list', function (): void {
    $category = CategoryFactory::new()->create(['slug' => 'window-type']);
    $product = ProductFactory::new()->published()->create(['category_id' => $category->id]);
    ProductFactory::new()->create(['category_id' => $category->id, 'status' => 'draft']);
    ProductFactory::new()->create(['category_id' => $category->id, 'status' => 'archived']);

    $this->getJson('/api/v1/storefront/categories/window-type/products')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.products.name', $product->name)
        ->assertJsonPath('data.0.products.slug', $product->slug);
});

it('returns an empty page for an existing category without products', function (): void {
    CategoryFactory::new()->create(['slug' => 'kitchen-appliances']);

    $this->getJson('/api/v1/storefront/categories/kitchen-appliances/products')
        ->assertOk()
        ->assertJsonPath('data', [])
        ->assertJsonPath('meta.total', 0);
});

it('returns 404 for an unknown category slug', function (): void {
    $this->getJson('/api/v1/storefront/categories/missing-category/products')
        ->assertNotFound();
});

it('returns the right sale fields without changing the current price', function (?int $comparison, ?string $amount, bool $onSale): void {
    $category = CategoryFactory::new()->create(['slug' => 'window-type']);
    ProductFactory::new()->published()->create([
        'category_id' => $category->id,
        'price_centavos' => 3144500,
        'compare_at_price_centavos' => $comparison,
    ]);

    $this->getJson('/api/v1/storefront/categories/window-type/products')
        ->assertOk()
        ->assertJsonPath('data.0.products.price.amount', '31445.00')
        ->assertJsonPath('data.0.products.price.currency', 'PHP')
        ->assertJsonPath('data.0.products.price.compare_at_amount', $amount)
        ->assertJsonPath('data.0.products.price.on_sale', $onSale);
})->with([
    'higher comparison price' => [3994500, '39945.00', true],
    'regular price without a comparison' => [null, null, false],
    'comparison equals the current price' => [3144500, null, false],
    'comparison is lower than the current price' => [3000000, null, false],
]);

it('returns five cards per page and uses the product ID to break name ties', function (): void {
    $category = CategoryFactory::new()->create(['slug' => 'window-type']);
    $products = ProductFactory::new()->published()->count(6)->create([
        'category_id' => $category->id,
        'name' => 'Window Type AC',
    ]);

    $firstPage = $this->getJson('/api/v1/storefront/categories/window-type/products?page=1')
        ->assertOk()
        ->assertJsonCount(5, 'data')
        ->assertJsonPath('meta.current_page', 1)
        ->assertJsonPath('meta.per_page', 5)
        ->assertJsonPath('meta.total', 6);
    $this->getJson('/api/v1/storefront/categories/window-type/products?page=2')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.current_page', 2)
        ->assertJsonPath('data.0.products.id', $products->last()->id);

    expect(collect($firstPage->json('data'))->pluck('products.id')->all())
        ->toBe($products->take(5)->pluck('id')->all());
});

it('returns the expected products for each level of the air conditioning tree', function (string $categorySlug, array $expectedSlugs, string $query = ''): void {
    $airConditioning = CategoryFactory::new()->create(['slug' => 'air-conditioning']);
    $windowType = CategoryFactory::new()->create(['slug' => 'window-type', 'parent_id' => $airConditioning->id]);
    $splitType = CategoryFactory::new()->create(['slug' => 'split-type', 'parent_id' => $airConditioning->id]);

    ProductFactory::new()->published()->create(['category_id' => $airConditioning->id, 'slug' => 'aircon-overview']);
    ProductFactory::new()->published()->create(['category_id' => $windowType->id, 'slug' => 'example-window-ac']);
    ProductFactory::new()->published()->create(['category_id' => $splitType->id, 'slug' => 'example-split-ac']);
    ProductFactory::new()->create(['category_id' => $splitType->id, 'slug' => 'draft-split-ac']);
    ProductFactory::new()->published()->create(['slug' => 'unrelated-product']);

    $response = $this->getJson("/api/v1/storefront/categories/{$categorySlug}/products{$query}")
        ->assertOk()
        ->assertJsonPath('meta.total', count($expectedSlugs));

    expect(collect($response->json('data'))->pluck('products.slug')->sort()->values()->all())
        ->toBe($expectedSlugs);
})->with([
    'parent includes both child categories and its own products' => [
        'air-conditioning', ['aircon-overview', 'example-split-ac', 'example-window-ac'],
    ],
    'direct mode excludes child categories' => [
        'air-conditioning', ['aircon-overview'], '?direct=1',
    ],
    'window type leaves out its parent and sibling products' => [
        'window-type', ['example-window-ac'],
    ],
]);
