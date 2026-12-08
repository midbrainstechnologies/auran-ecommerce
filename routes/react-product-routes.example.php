<?php

use App\Http\Controllers\Api\ReactProductController;
use Illuminate\Support\Facades\Route;

// Product listing data API.
Route::get('/react-api/products', [ReactProductController::class, 'index'])
    ->name('react.products.index');

// React-powered shop page. Keep the existing product detail route unchanged.
Route::view('/shop', 'react-shop')->name('storefront.products.index');
