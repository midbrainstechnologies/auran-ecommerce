<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('mysql')->create('product_reviews', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('order_table_id');
            $table->unsignedTinyInteger('rating');
            $table->string('title', 120)->nullable();
            $table->text('review');
            $table->enum('status', ['pending', 'approved', 'rejected', 'hidden'])->default('pending');
            $table->timestamps();
            $table->unique(['product_id', 'user_id'], 'product_reviews_product_user_unique');
            $table->index(['product_id', 'status', 'created_at'], 'product_reviews_public_idx');
            $table->index(['status', 'created_at'], 'product_reviews_moderation_idx');
        });
    }

    public function down(): void
    {
        Schema::connection('mysql')->dropIfExists('product_reviews');
    }
};
