<?php

use App\Http\Controllers\API\V1\Storefront\CartController;
use App\Http\Controllers\API\V1\Storefront\HomepageSlideController;
use App\Http\Controllers\API\V1\Storefront\InquiryController;
use App\Http\Controllers\API\V1\Storefront\ProductController;
use App\Http\Controllers\API\V1\Storefront\ReviewController;
use Illuminate\Support\Facades\Route;

Route::prefix('storefront')->middleware('throttle:90,1')->group(function () {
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
    Route::get('/cart', [CartController::class, 'show']);
    Route::patch('/cart/items/{item}', [CartController::class, 'update'])->whereNumber('item');
    Route::delete('/cart/items/{item}', [CartController::class, 'destroy'])->whereNumber('item');
    Route::put('/cart/coupon', [CartController::class, 'applyCoupon']);
    Route::delete('/cart/coupon', [CartController::class, 'removeCoupon']);
    Route::post('/cart/checkout', [CartController::class, 'checkout']);
    Route::post('/inquiries', [InquiryController::class, 'store'])->middleware('throttle:post-inquiries');
});
