<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\InventoryController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\CouponController;
use App\Http\Controllers\Admin\ProductReviewController;
use App\Http\Controllers\Admin\AbandonedCartController;
use App\Http\Controllers\Admin\HomepageBannerController;
use App\Http\Controllers\Admin\FeaturedCollectionController;
use App\Http\Controllers\Admin\HomepageSectionController;
use App\Http\Controllers\Admin\MenuManagementController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->group(function () {
    Route::middleware('guest:admin')->group(function () {
        Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1')->name('login.submit');
    });

    Route::middleware('admin.auth')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/', DashboardController::class)->name('dashboard');

        Route::middleware('admin.permission:categories.manage')->group(function () {
            Route::get('/menu-management', [MenuManagementController::class, 'index'])->name('menu.index');
            Route::post('/menu-management', [MenuManagementController::class, 'update'])->name('menu.update');
        });

        Route::middleware('admin.permission:products.manage')->group(function () {
            Route::get('/homepage-sections', [HomepageSectionController::class, 'index'])->name('homepage-sections.index');
            Route::post('/homepage-sections', [HomepageSectionController::class, 'store'])->name('homepage-sections.store');
            Route::put('/homepage-sections/{id}', [HomepageSectionController::class, 'update'])->whereNumber('id')->name('homepage-sections.update');
            Route::delete('/homepage-sections/{id}', [HomepageSectionController::class, 'destroy'])->whereNumber('id')->name('homepage-sections.destroy');
            Route::get('/homepage-banners', [HomepageBannerController::class, 'index'])->name('homepage-banners.index');
            Route::get('/featured-collections', [FeaturedCollectionController::class, 'index'])->name('featured-collections.index');
            Route::post('/featured-collections', [FeaturedCollectionController::class, 'store'])->name('featured-collections.store');
            Route::put('/featured-collections/{id}', [FeaturedCollectionController::class, 'update'])->whereNumber('id')->name('featured-collections.update');
            Route::delete('/featured-collections/{id}', [FeaturedCollectionController::class, 'destroy'])->whereNumber('id')->name('featured-collections.destroy');
            Route::put('/featured-collections-heading', [FeaturedCollectionController::class, 'updateHeading'])->name('featured-collections.heading');
            Route::post('/homepage-banners', [HomepageBannerController::class, 'store'])->name('homepage-banners.store');
            Route::put('/homepage-banners/{id}', [HomepageBannerController::class, 'update'])->whereNumber('id')->name('homepage-banners.update');
            Route::patch('/homepage-banners/{id}/activate', [HomepageBannerController::class, 'activate'])->whereNumber('id')->name('homepage-banners.activate');
            Route::delete('/homepage-banners/{id}', [HomepageBannerController::class, 'destroy'])->whereNumber('id')->name('homepage-banners.destroy');
        });

        Route::middleware('admin.permission:products.view')->group(function () {
            Route::get('/products', [ProductController::class, 'index'])->name('products.index');
            Route::get('/products/browse', [ProductController::class, 'browse'])->name('products.browse');
        });
        Route::middleware('admin.permission:products.manage')->group(function () {
            Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
            Route::post('/products', [ProductController::class, 'store'])->name('products.store');
            Route::get('/products/{id}/edit', [ProductController::class, 'edit'])->whereNumber('id')->name('products.edit');
            Route::put('/products/{id}', [ProductController::class, 'update'])->whereNumber('id')->name('products.update');
            Route::patch('/products/{id}/deactivate', [ProductController::class, 'deactivate'])->whereNumber('id')->name('products.deactivate');
            Route::delete('/products/{id}', [ProductController::class, 'destroy'])->whereNumber('id')->name('products.destroy');
        });


        Route::middleware('admin.permission:products.manage')->group(function () {
            Route::get('/reviews', [ProductReviewController::class, 'index'])->name('reviews.index');
            Route::patch('/reviews/{id}', [ProductReviewController::class, 'update'])->whereNumber('id')->name('reviews.update');
            Route::delete('/reviews/{id}', [ProductReviewController::class, 'destroy'])->whereNumber('id')->name('reviews.destroy');
            Route::patch('/review-media/{mediaId}', [ProductReviewController::class, 'updateMedia'])->whereNumber('mediaId')->name('reviews.media.update');
        });

        Route::middleware('admin.permission:inventory.view')->group(function () {
            Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
            Route::get('/inventory/history', [InventoryController::class, 'history'])->name('inventory.history');
        });
        Route::middleware('admin.permission:inventory.manage')->group(function () {
            Route::post('/inventory/adjust', [InventoryController::class, 'adjust'])->name('inventory.adjust');
        });

        Route::middleware('admin.permission:orders.view')->group(function () {
            Route::get('/abandoned-carts', [AbandonedCartController::class, 'index'])->name('abandoned-carts.index');
        });

        Route::middleware('admin.permission:orders.view')->group(function () {
            Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
            Route::get('/orders/{id}', [OrderController::class, 'show'])->whereNumber('id')->name('orders.show');
        });
        Route::middleware('admin.permission:orders.manage')->group(function () {
            Route::put('/orders/{id}', [OrderController::class, 'update'])->whereNumber('id')->name('orders.update');
            Route::post('/orders/{id}/cancel', [OrderController::class, 'cancel'])->whereNumber('id')->name('orders.cancel');
        });

        Route::middleware('admin.permission:customers.view')->group(function () {
            Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
            Route::get('/customers/export', [CustomerController::class, 'export'])->name('customers.export');
            Route::get('/customers/{id}', [CustomerController::class, 'show'])->whereNumber('id')->name('customers.show');
        });

        Route::middleware('admin.permission:coupons.manage')->group(function () {
            Route::get('/coupons', [CouponController::class, 'index'])->name('coupons.index');
            Route::post('/coupons', [CouponController::class, 'store'])->name('coupons.store');
            Route::put('/coupons/{id}', [CouponController::class, 'update'])->whereNumber('id')->name('coupons.update');
            Route::delete('/coupons/{id}', [CouponController::class, 'destroy'])->whereNumber('id')->name('coupons.destroy');
        });

        Route::middleware('admin.permission:categories.view')->group(function () {
            Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
            Route::get('/subcategories', [CategoryController::class, 'subcategories'])->name('subcategories.index');
            Route::get('/child-categories', [CategoryController::class, 'childCategories'])->name('child-categories.index');
        });
        Route::middleware('admin.permission:categories.manage')->group(function () {
            Route::post('/categories', [CategoryController::class, 'storeCategory'])->name('categories.store');
            Route::put('/categories/{id}', [CategoryController::class, 'updateCategory'])->whereNumber('id')->name('categories.update');
            Route::delete('/categories/{id}', [CategoryController::class, 'destroyCategory'])->whereNumber('id')->name('categories.destroy');

            Route::post('/subcategories', [CategoryController::class, 'storeSubcategory'])->name('subcategories.store');
            Route::put('/subcategories/{id}', [CategoryController::class, 'updateSubcategory'])->whereNumber('id')->name('subcategories.update');
            Route::delete('/subcategories/{id}', [CategoryController::class, 'destroySubcategory'])->whereNumber('id')->name('subcategories.destroy');

            Route::post('/child-categories', [CategoryController::class, 'storeChildCategory'])->name('child-categories.store');
            Route::put('/child-categories/{id}', [CategoryController::class, 'updateChildCategory'])->whereNumber('id')->name('child-categories.update');
            Route::delete('/child-categories/{id}', [CategoryController::class, 'destroyChildCategory'])->whereNumber('id')->name('child-categories.destroy');
        });
    });
});
