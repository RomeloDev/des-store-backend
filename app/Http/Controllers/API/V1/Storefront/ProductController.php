<?php

namespace App\Http\Controllers\API\V1\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Resources\Storefront\ProductDetailResource;
use App\Models\Product;

class ProductController extends Controller
{
    public function show(string $slug): ProductDetailResource
    {
        $product = Product::query()
            ->where('slug', $slug)
            ->where('status', 'published')
            ->with([
                'brand',
                'category',
                'images',
                'inventoryRows' => fn ($rows) => $rows
                    ->whereHas('branch', fn ($branch) => $branch->where('is_active', true))
                    ->with('branch'),
            ])
            ->firstOrFail();

        return new ProductDetailResource($product);
    }
}
