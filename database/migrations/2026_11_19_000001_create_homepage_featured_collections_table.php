<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('homepage_featured_collections', function (Blueprint $table) {
            $table->id();
            $table->string('section_title', 120)->default('Featured Collections');
            $table->string('title', 120);
            $table->string('image_path', 500);
            $table->unsignedBigInteger('category_id')->nullable()->index();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('homepage_featured_collections'); }
};
