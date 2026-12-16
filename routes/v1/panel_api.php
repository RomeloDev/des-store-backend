<?php

use App\Http\Controllers\API\V1\Auth\LoginController;
use App\Http\Controllers\API\V1\Auth\LogoutController;
use App\Http\Controllers\API\V1\Auth\MeController;
use App\Http\Controllers\API\V1\Staff\InquiryController;
use App\Http\Controllers\API\V1\Staff\InquiryDraftController;
use App\Http\Controllers\API\V1\Staff\InventoryController;
use App\Http\Controllers\API\V1\Staff\OrderController;
use App\Http\Controllers\API\V1\Staff\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('panel')->group(function () {
    Route::post('/login', LoginController::class)->middleware('throttle:panel-login');
    Route::post('/logout', LogoutController::class)->middleware('auth:web');

    // protected routes for authenticated users
    Route::get('/me', MeController::class)->middleware('auth:sanctum');
    Route::get('/orders', [OrderController::class, 'index'])->middleware('auth:sanctum');
    Route::get('/orders/{reference}', [OrderController::class, 'show'])->whereUlid('reference')->middleware('auth:sanctum');
    Route::patch('/orders/{reference}/status', [OrderController::class, 'updateStatus'])->whereUlid('reference')->middleware('auth:sanctum');
    Route::get('/inventory', [InventoryController::class, 'index'])->middleware('auth:sanctum');
    Route::patch('/inventory/{inventory}', [InventoryController::class, 'update'])->whereNumber('inventory')->middleware('auth:sanctum');
    Route::get('/inquiries', [InquiryController::class, 'index'])->middleware('auth:sanctum');
    Route::post('/inquiries/{inquiry}/draft', InquiryDraftController::class)->whereNumber('inquiry')->middleware(['auth:sanctum', 'throttle:inquiry-drafts']);
    Route::patch('/inquiries/{inquiry}/status', [InquiryController::class, 'updateStatus'])->whereNumber('inquiry')->middleware('auth:sanctum');
    Route::get('/users', [UserController::class, 'index'])->middleware('auth:sanctum');
});
