<?php

use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\TorobProductFeedController;
use App\Http\Middleware\ValidateTorobToken;
use Illuminate\Support\Facades\Route;

Route::post('/torob_api/v3/products', TorobProductFeedController::class)
    ->middleware(ValidateTorobToken::class)
    ->name('torob.products.v3');

Route::prefix('v1')->middleware('throttle:60,1')->group(function () {
    Route::get('/products', [CatalogController::class, 'products'])->name('api.v1.products');
    Route::get('/products/{id}', [CatalogController::class, 'product'])->whereNumber('id')->name('api.v1.products.show');
    Route::get('/categories', [CatalogController::class, 'categories'])->name('api.v1.categories');
});

// Payment callback (no auth required, handled by payment gateway)
Route::match(['get', 'post'], '/payment/callback/{orderId}', [PaymentController::class, 'callback'])->name('payment.callback');
