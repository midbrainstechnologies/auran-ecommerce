<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql';

    public function up(): void
    {
        Schema::connection('mysql')->create('homepage_sections', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->enum('section_type', ['products', 'category', 'subcategory', 'child_category'])->default('products');
            $table->enum('product_source', ['all', 'bestseller', 'new', 'featured', 'manual'])->default('all');
            $table->unsignedBigInteger('category_id')->nullable()->index();
            $table->unsignedBigInteger('subcategory_id')->nullable()->index();
            $table->unsignedBigInteger('child_category_id')->nullable()->index();
            $table->json('manual_product_ids')->nullable();
            $table->unsignedTinyInteger('product_limit')->default(10);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('mysql')->dropIfExists('homepage_sections');
    }
};
