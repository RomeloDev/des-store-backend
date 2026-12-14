<?php

namespace App\Http\Controllers\API\V1\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Resources\Storefront\ProductCardResource;
use App\Http\Resources\Storefront\ProductDetailResource;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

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

    public function indexByCategory(Request $request, string $slug): JsonResponse
    {
        $category = Category::query()->where('slug', $slug)->firstOrFail();
        $categoryIds = $request->boolean('direct')
            ? [$category->id]
            : $category->children()->pluck('id')->push($category->id);

        $products = Product::query()
            ->whereIn('category_id', $categoryIds)
            ->where('status', 'published')
            ->orderBy('name')
            ->orderBy('id')
            ->with(['brand', 'images'])
            ->paginate(5, ['id', 'brand_id', 'name', 'slug', 'price_centavos', 'compare_at_price_centavos'])
            ->appends($request->only('direct'));

        return ProductCardResource::collection($products)->response();
    }

    public function showByCategory(string $slug): JsonResponse
    {
        $category = Category::query()->where('slug', $slug)->firstOrFail();

        return response()->json([
            'data' => [
                'id' => $category->id,
                'name' => $category->name,
                'icon' => $category->icon_url,
                'slug' => $category->slug,
                'children' => $category->children()->get(['name', 'slug'])->toArray(),
            ],
        ]);
    }

    public function indexCategories(): JsonResponse
    {
        $categories = Cache::remember('storefront:categories:index', 600, function (): array {
            return Category::query()
                ->whereNull('parent_id')
                ->orderBy('name')
                ->get(['name', 'slug'])
                ->toArray();
        });

        return response()->json(['data' => $categories]);
    }

    protected function collectCategoryIds(int $parentId, \Illuminate\Support\Collection $groupedCategories): array
    {
        $categoryIds = [$parentId];

        if ($groupedCategories->has($parentId)) {
            foreach ($groupedCategories->get($parentId) as $childCategory) {
                $categoryIds = array_merge($categoryIds, $this->collectCategoryIds($childCategory->id, $groupedCategories));
            }
        }

        return $categoryIds;
    }

    public function featured(): JsonResponse
    {
        $categories = Category::query()->get(['id', 'name', 'slug', 'parent_id']);

        $childrenByParent = $categories->groupBy('parent_id');
        $sections = [];

        foreach ($categories->whereNull('parent_id')->sortBy('name') as $root) {
            $categoryIds = $this->collectCategoryIds($root->id, $childrenByParent);

            $products = Product::query()
            ->whereIn('category_id', $categoryIds)
            ->where('status', 'published')
            ->with(['brand', 'images'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(4)
            ->get();

            if ($products->isEmpty()) {
                continue;
            }

            $sections[] = [
                'category' => ['name' => $root->name, 'slug' => $root->slug],
                'products' => ProductCardResource::collection($products),
            ];
        }

        return response()->json(['data' => $sections,]);
    }
}
