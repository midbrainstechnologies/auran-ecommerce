<?php

use App\Http\Controllers\Api\ReactProductDetailController;
use Illuminate\Support\Facades\Route;

// Read-only product detail data endpoint.
Route::get('/react-api/products/{product}', ReactProductDetailController::class)
    ->whereNumber('product')
    ->name('react.products.show');

// React product detail page; replace the old Blade product display route.
Route::view('/products/{product}', 'react-product-detail')
    ->whereNumber('product')
    ->name('storefront.products.show');
