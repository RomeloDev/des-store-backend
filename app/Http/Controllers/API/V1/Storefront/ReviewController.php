<?php

namespace App\Http\Controllers\API\V1\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Resources\Storefront\ReviewResource;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function index(string $slug): JsonResponse
    {
        // Retrieve the product by slug
        $product = Product::query()
            ->where('slug', $slug)
            ->where('status', 'published')
            ->firstOrFail();

        // Get the reviews for the product
        $reviews = $product->reviews()->get();

        return ReviewResource::collection($reviews)->response();
    }

    public function store(Request $request, string $slug): JsonResponse
    {
        $product = Product::query()
            ->where('slug', $slug)
            ->where('status', 'published')
            ->firstOrFail();

        $validated = $request->validate([
            'content' => ['required', 'string', 'min:10', 'max:2000'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'reviewer_name'  => ['nullable', 'string', 'max:255'],
            'reviewer_email' => ['nullable', 'email', 'max:255'],
        ]);

        $review = $product->reviews()->create($validated);

        return (new ReviewResource($review))->response()->setStatusCode(201);
    }
}
