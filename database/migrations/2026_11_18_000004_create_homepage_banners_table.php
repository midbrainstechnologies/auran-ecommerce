<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('homepage_banners', function(Blueprint $table) {
            $table->id(); $table->string('title')->nullable(); $table->text('subtitle')->nullable();
            $table->string('starting_price',80)->nullable(); $table->string('button_text',80)->default('Shop Now');
            $table->string('button_url',500)->default('/shop'); $table->string('image_path',500);
            $table->boolean('is_active')->default(false)->index(); $table->unsignedInteger('sort_order')->default(0); $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('homepage_banners'); }
};
