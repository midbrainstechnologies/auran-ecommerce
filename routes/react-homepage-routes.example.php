<?php

use App\Http\Controllers\Api\ReactHomeController;
use Illuminate\Support\Facades\Route;

// React homepage data endpoint. Kept in web.php so it uses the existing session cart.
Route::get('/react-api/homepage', ReactHomeController::class)
    ->name('react.homepage.data');
