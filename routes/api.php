<?php

use App\Http\Controllers\MobileApi\AddressController;
use App\Http\Controllers\MobileApi\AuthController;
use App\Http\Controllers\MobileApi\CartController;
use App\Http\Controllers\MobileApi\CategoryController;
use App\Http\Controllers\MobileApi\CouponController;
use App\Http\Controllers\MobileApi\LocationController;
use App\Http\Controllers\MobileApi\MainController;
use App\Http\Controllers\MobileApi\OrderController;
use App\Http\Controllers\MobileApi\ProductController;
use App\Http\Controllers\MobileApi\ProfileController;
use App\Http\Controllers\MobileApi\WishlistController;
use App\Http\Controllers\MobileApi\ProductReviewController;
use App\Http\Middleware\ApiAppToken;
use App\Http\Middleware\ApiUserAuth;
use App\Http\Middleware\ApiOptionalUserAuth;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\MobileApi\PincodeController;

/*
 | Mobile app API (E-COM Postman collection). URL prefix /api is added by Laravel.
 | Every request needs the `token_mail` + `token` headers; everything except
 | register / resend-otp / login also needs the `user_token` header returned by login.
 */

// Razorpay server-to-server webhook (no app/customer authentication)
Route::post('/razorpay/webhook', [OrderController::class, 'webhook'])
    ->middleware('throttle:60,1');

Route::middleware(ApiAppToken::class)->group(function () {
    // Public
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('/resend-otp', [AuthController::class, 'resendOtp'])->middleware('throttle:10,1');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:20,1');
    Route::post('/password-login', [\App\Http\Controllers\MobileApi\AuthController::class, 'passwordLogin']);
    Route::post('/firebase-login', [\App\Http\Controllers\MobileApi\AuthController::class, 'firebaseLogin']);
    Route::post('/password/forgot', [\App\Http\Controllers\MobileApi\AuthController::class, 'forgotPassword']);
    Route::post('/password/reset', [\App\Http\Controllers\MobileApi\AuthController::class, 'resetPassword']);

    // Public catalogue: app credentials required; customer login is optional.
    Route::middleware(ApiOptionalUserAuth::class)->group(function () {
        Route::match(['get', 'post'], '/main', [MainController::class, 'main']);
        Route::match(['get', 'post'], '/products', [ProductController::class, 'products']);
        Route::match(['get', 'post'], '/category', [CategoryController::class, 'index']);
        Route::get('/search-suggest', [ProductController::class, 'searchSuggest']);
        Route::post('/pincode-check', [PincodeController::class, 'check']);
    });

    // Authenticated customer APIs
    Route::middleware(ApiUserAuth::class)->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/location', [LocationController::class, 'location']);
        Route::post('/profile', [ProfileController::class, 'profile']);
        Route::post('/wishlist', [WishlistController::class, 'wishlist']);
        Route::post('/cart', [CartController::class, 'cart']);
        Route::post('/checkout', [OrderController::class, 'checkout'])->middleware('throttle:10,1');
        Route::post('/coupons', [CouponController::class, 'index']);
        Route::post('/coupon', [CouponController::class, 'apply'])->middleware('throttle:20,1');
        Route::post('/coupon-delete', [CouponController::class, 'remove']);
        Route::post('/select-address', [AddressController::class, 'select']);
        Route::post('/address-delete', [AddressController::class, 'delete']);
        Route::match(['get', 'post'], '/order-detail', [OrderController::class, 'detail']);
        Route::post('/update-payment', [OrderController::class, 'updatePayment'])->middleware('throttle:20,1');
        Route::post('/payment/verify', [OrderController::class, 'updatePayment'])->middleware('throttle:20,1');
        Route::match(['get', 'post'], '/order-list', [OrderController::class, 'list']);
        Route::post('/product-reviews', [ProductReviewController::class, 'store'])->middleware('throttle:10,1');
    });
});
