<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * New tables used only by the mobile API. Legacy tables (user, product,
 * stock_table, address, order_table, cart, coupons, wishlist...) are not altered.
 */
return new class extends Migration
{
    private const CONNECTION = 'mysql';

    public function up(): void
    {
        $schema = Schema::connection(self::CONNECTION);

        $schema->create('api_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->char('token_hash', 64)->unique();
            $table->string('device', 150)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        // Server-side cart for logged-in app users (legacy `cart` only holds placed orders).
        $schema->create('api_cart_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('stock_id');
            $table->unsignedInteger('quantity');
            $table->timestamps();
            $table->unique(['user_id', 'stock_id']);
            $table->index('product_id');
        });

        $schema->create('api_cart_coupons', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->primary();
            $table->string('code', 60);
            $table->timestamps();
        });

        $schema->create('api_user_locations', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->primary();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('city', 150)->nullable();
            $table->string('state', 150)->nullable();
            $table->string('pin_zip', 10)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        $schema = Schema::connection(self::CONNECTION);
        foreach (['api_user_locations', 'api_cart_coupons', 'api_cart_items', 'api_tokens'] as $t) {
            $schema->dropIfExists($t);
        }
    }
};
