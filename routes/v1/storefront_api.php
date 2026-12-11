<?php

use App\Http\Controllers\API\V1\Storefront\HomepageSlideController;
use App\Http\Controllers\API\V1\Storefront\ProductController;
use Illuminate\Support\Facades\Route;

Route::prefix('storefront')->group(function () {
    Route::get('/products/{slug}', [ProductController::class, 'show'])
        ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*');
    Route::get('/categories/{slug}/products', [ProductController::class, 'indexByCategory']);
    Route::get('/categories/{slug}', [ProductController::class, 'showByCategory']);
    Route::get('/categories', [ProductController::class, 'indexCategories']);
    Route::get('/homepage-slides', [HomepageSlideController::class, 'index']);
    Route::get('/featured-products', [ProductController::class, 'featured']);
});
