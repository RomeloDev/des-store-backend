<?php

use App\Http\Controllers\API\V1\Storefront\CartController;
use App\Http\Controllers\API\V1\Storefront\HomepageSlideController;
use App\Http\Controllers\API\V1\Storefront\ProductController;
use App\Http\Controllers\API\V1\Storefront\ReviewController;
use Illuminate\Support\Facades\Route;

Route::prefix('storefront')->middleware('throttle:60,1')->group(function () {
    Route::get('/products/{slug}', [ProductController::class, 'show'])
        ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*');
    Route::get('/categories/{slug}/products', [ProductController::class, 'indexByCategory']);
    Route::get('/categories/{slug}', [ProductController::class, 'showByCategory']);
    Route::get('/categories', [ProductController::class, 'indexCategories']);
    Route::get('/homepage-slides', [HomepageSlideController::class, 'index']);
    Route::get('/featured-products', [ProductController::class, 'featured']);
    Route::get('/products/{slug}/reviews', [ReviewController::class, 'index']);
    Route::post('/products/{slug}/reviews', [ReviewController::class, 'store'])->middleware('throttle:review-submissions');
    Route::post('/cart/items', [CartController::class, 'store']);
});
