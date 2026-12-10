<?php

use App\Http\Resources\Storefront\ProductDetailResource;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

it('formats current and comparison prices in the product detail resource', function (int $centavos, string $amount, ?int $comparison, ?string $compareAtAmount): void {
    $resource = new ProductDetailResource((object) [
        'slug' => 'test-product',
        'name' => 'Test product',
        'kind' => 'appliance',
        'sku' => 'SKU-TEST',
        'short_description' => null,
        'description' => null,
        'price_centavos' => $centavos,
        'compare_at_price_centavos' => $comparison,
        'specifications' => null,
        'brand' => (object) ['name' => 'Test Brand', 'slug' => 'test-brand'],
        'category' => (object) ['name' => 'Test Category', 'slug' => 'test-category'],
        'images' => new Collection,
        'inventoryRows' => new Collection,
    ]);

    $data = $resource->toArray(new Request);

    expect($data['price'])
        ->toHaveCount(4)
        ->and($data['price']['amount'])->toBe($amount)
        ->and($data['price']['currency'])->toBe('PHP')
        ->and($data['price']['compare_at_amount'])->toBe($compareAtAmount)
        ->and($data['price']['on_sale'])->toBe($compareAtAmount !== null);
})->with([
    'pads single-digit centavos' => [5, '0.05', null, null],
    'preserves two decimals for whole pesos' => [1082000, '10820.00', null, null],
    'preserves centavos next to whole pesos' => [1082001, '10820.01', null, null],
    'shows a higher comparison price' => [3144500, '31445.00', 3994500, '39945.00'],
]);
