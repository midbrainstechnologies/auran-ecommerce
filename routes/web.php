<?php

use App\Http\Controllers\Api\ReactCartController;
use App\Http\Controllers\Api\ReactCategoryController;
use App\Http\Controllers\Api\ReactHomeController;
use App\Http\Controllers\Api\ReactBannerController;
use App\Http\Controllers\Api\ReactProductController;
use App\Http\Controllers\Api\ReactProductDetailController;
use App\Http\Controllers\Api\ProductReviewController;
use App\Http\Controllers\Api\RecentlyViewedController;
use App\Http\Controllers\Storefront\CheckoutController;
use App\Http\Controllers\Storefront\AccountController;
use App\Http\Controllers\Storefront\WishlistController;
use App\Support\CartRecovery;
use Illuminate\Support\Facades\Route;

Route::view('/', 'react-preview')->name('storefront.home');
Route::view('/health-ui', 'storefront.health')->name('storefront.health');
Route::view('/react-preview', 'react-preview')->name('storefront.react-preview');

// React storefront pages.
Route::view('/shop', 'react-shop')->name('storefront.products.index');
Route::view('/products/{product}', 'react-product-detail')
    ->whereNumber('product')
    ->name('storefront.products.show');
Route::view('/cart', 'react-cart')->name('storefront.cart.index');
Route::get('/cart-recovery/{token}', function (\Illuminate\Http\Request $request, string $token) {
    $record = \Illuminate\Support\Facades\DB::connection('mysql')->table('cart_recovery_carts')
        ->where('token', $token)->whereNotNull('consented_at')->first();

    if (!$record || $record->recovered_at || !$record->last_activity_at || \Illuminate\Support\Carbon::parse($record->last_activity_at)->lt(now()->subDays(30))) {
        return redirect()->route('storefront.cart.index')->with('error', 'This cart recovery link is no longer available.');
    }

    // Email security scanners often open links automatically. Restoring a cart
    // must not mark it recovered; only successful order placement does that.
    $request->session()->put('cart', json_decode($record->cart_payload, true) ?: []);

    return redirect()->route('storefront.cart.index')->with('success', 'Your bag has been restored.');
})->name('cart-recovery.restore');

Route::view('/checkout', 'react-checkout')->name('storefront.checkout');
Route::view('/order-success', 'react-order-success')->name('storefront.checkout.success');
Route::view('/account', 'react-account')->name('storefront.account');
Route::post('/react-api/account/email-otp/send-login', [
    \App\Http\Controllers\Storefront\AccountController::class,
    'sendLoginOtp'
]);

Route::post('/react-api/account/email-register', [AccountController::class, 'emailRegister'])->middleware('throttle:5,1')->name('react.account.email-register');
Route::post('/react-api/account/password/forgot', [AccountController::class, 'forgotPassword'])->middleware('throttle:5,1')->name('react.account.password.forgot');
Route::post('/react-api/account/password/reset', [AccountController::class, 'resetPassword'])->middleware('throttle:6,1')->name('react.account.password.reset');
Route::post('/react-api/account/email-login', [AccountController::class, 'emailLogin'])->middleware('throttle:10,1')->name('react.account.email-login');
Route::post('/react-api/account/firebase-login', [AccountController::class, 'firebaseLogin'])->middleware('throttle:10,1')->name('react.account.firebase-login');
Route::post('/react-api/account/email-otp/resend', [AccountController::class, 'resendEmailOtp'])->middleware('throttle:3,1')->name('react.account.email-otp.resend');
Route::post('/react-api/account/email-otp/verify', [AccountController::class, 'verifyEmailOtp'])->middleware('throttle:6,1')->name('react.account.email-otp.verify');
Route::get('/react-api/account', [AccountController::class, 'show'])->name('react.account.show');
Route::get('/react-api/account/orders', [AccountController::class, 'listOrders'])->middleware('customer.session')->name('react.account.orders.index');
Route::get('/react-api/wishlist', [WishlistController::class, 'index'])->name('react.wishlist.index');
Route::post('/react-api/wishlist', [WishlistController::class, 'store'])->middleware('throttle:20,1')->name('react.wishlist.store');
Route::delete('/react-api/wishlist/{wishlistId}', [WishlistController::class, 'destroy'])->whereNumber('wishlistId')->name('react.wishlist.destroy');
Route::get('/react-api/account/orders/{orderId}', [AccountController::class, 'orderDetails'])->whereNumber('orderId')->middleware('customer.session')->name('react.account.orders.show');
Route::post('/react-api/account/orders/{orderId}/cancel', [AccountController::class, 'cancelOrder'])->whereNumber('orderId')->middleware(['customer.session', 'throttle:5,1'])->name('react.account.orders.cancel');
Route::put('/react-api/account/profile', [AccountController::class, 'updateProfile'])->middleware(['customer.session', 'throttle:10,1'])->name('react.account.profile.update');
Route::post('/react-api/account/register', [AccountController::class, 'register'])->middleware('throttle:5,1')->name('react.account.register');
Route::post('/react-api/account/addresses', [AccountController::class, 'addAddress'])->middleware(['customer.session', 'throttle:10,1'])->name('react.account.addresses.store');
Route::put('/react-api/account/addresses/{addressId}', [AccountController::class, 'updateAddress'])->middleware('customer.session')->whereNumber('addressId')->name('react.account.addresses.update');
Route::delete('/react-api/account/addresses/{addressId}', [AccountController::class, 'deleteAddress'])->middleware('customer.session')->whereNumber('addressId')->name('react.account.addresses.delete');
Route::post('/react-api/account/addresses/{addressId}/default', [AccountController::class, 'setDefaultAddress'])->middleware('customer.session')->whereNumber('addressId')->name('react.account.addresses.default');
Route::post('/react-api/account/logout', [AccountController::class, 'logout'])->name('react.account.logout');

Route::get('/react-api/checkout/summary', [CheckoutController::class, 'summary'])->name('react.checkout.summary');
Route::post('/react-api/checkout/coupon/apply', [CheckoutController::class, 'applyCoupon'])->middleware('throttle:10,1')->name('react.checkout.coupon.apply');
Route::delete('/react-api/checkout/coupon', [CheckoutController::class, 'removeCoupon'])->name('react.checkout.coupon.remove');
Route::post('/react-api/checkout/send-demo-otp', [CheckoutController::class, 'sendDemoOtp'])->middleware('throttle:5,1')->name('react.checkout.otp.send');
Route::post('/react-api/checkout/verify-demo-otp', [CheckoutController::class, 'verifyDemoOtp'])->middleware('throttle:10,1')->name('react.checkout.otp.verify');
Route::post('/react-api/checkout/place-order', [CheckoutController::class, 'placeOrder'])->middleware('throttle:5,1')->name('react.checkout.place');
Route::post('/react-api/checkout/razorpay/order', [CheckoutController::class, 'createRazorpayOrder'])->middleware('throttle:5,1')->name('react.checkout.razorpay.order');
Route::post('/react-api/checkout/razorpay/verify', [CheckoutController::class, 'verifyRazorpayPayment'])->middleware('throttle:10,1')->name('react.checkout.razorpay.verify');
Route::get('/react-api/checkout/success', [CheckoutController::class, 'success'])->name('react.checkout.success');

Route::post('/react-api/pincode-check', [CheckoutController::class, 'pincodeCheck'])->middleware('throttle:20,1')->name('react.pincode.check');

// Existing Laravel cart write endpoints are intentionally retained.
Route::post('/cart/items', [\App\Http\Controllers\Storefront\CartController::class, 'store'])
    ->name('storefront.cart.store');
Route::post('/cart/items/update', [\App\Http\Controllers\Storefront\CartController::class, 'update'])
    ->name('storefront.cart.update');
Route::post('/cart/items/remove', [\App\Http\Controllers\Storefront\CartController::class, 'destroy'])
    ->name('storefront.cart.remove');
Route::post('/cart/clear', [\App\Http\Controllers\Storefront\CartController::class, 'clear'])
    ->name('storefront.cart.clear');

// React data APIs.
Route::get('/react-api/banners', ReactBannerController::class)->name('react.banners.index');
Route::get('/react-api/homepage', ReactHomeController::class)
    ->name('react.homepage.data');
Route::get('/react-api/categories', ReactCategoryController::class)->name('react.categories.index');
Route::get('/react-api/products', [ReactProductController::class, 'index'])
    ->name('react.products.index');
Route::get('/react-api/products/{product}', ReactProductDetailController::class)
    ->whereNumber('product')
    ->name('react.products.show');
Route::post('/react-api/products/{productId}/reviews', [ProductReviewController::class, 'store'])
    ->whereNumber('productId')
    ->middleware(['customer.session', 'throttle:3,10'])
    ->name('react.products.reviews.store');
Route::get('/react-api/recently-viewed', RecentlyViewedController::class)
    ->name('react.products.recently-viewed');

Route::post('/react-api/cart/items', [ReactCartController::class, 'store'])
    ->name('react.cart.store');
Route::post('/react-api/cart/recovery-consent', [ReactCartController::class, 'recoveryConsent'])->middleware('customer.session')->name('react.cart.recovery-consent');
Route::get('/react-api/cart', [ReactCartController::class, 'index'])
    ->name('react.cart.index');
Route::patch('/react-api/cart/items/{key}', [ReactCartController::class, 'update'])
    ->where('key', '[0-9]+:[0-9]+')
    ->name('react.cart.update');
Route::delete('/react-api/cart/items/{key}', [ReactCartController::class, 'destroy'])
    ->where('key', '[0-9]+:[0-9]+')
    ->name('react.cart.remove');

// shiprocket



// Keep all administration routes isolated in their own route file.
require __DIR__.'/admin.php';

