<?php

use App\Http\Resources\Storefront\ProductDetailResource;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

it('represents centavos as a decimal string with two digits', function (int $centavos, string $amount): void {
    $resource = new ProductDetailResource((object) [
        'slug' => 'test-product',
        'name' => 'Test product',
        'price_centavos' => $centavos,
        'specifications' => null,
        'brand' => (object) ['name' => 'Test Brand', 'slug' => 'test-brand'],
        'category' => (object) ['name' => 'Test Category', 'slug' => 'test-category'],
        'images' => new Collection,
        'inventoryRows' => new Collection,
    ]);

    $data = $resource->toArray(new Request);

    expect($data['price'])->toBe(['amount' => $amount, 'currency' => 'PHP']);
})->with([
    'pads single-digit centavos' => [5, '0.05'],
    'preserves two decimals for whole pesos' => [1082000, '10820.00'],
    'preserves centavos next to whole pesos' => [1082001, '10820.01'],
]);
