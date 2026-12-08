<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('mysql')->create('storefront_menu_settings', function (Blueprint $table) {
            $table->id();
            $table->string('entity_type', 24);
            $table->unsignedBigInteger('entity_id');
            $table->boolean('is_visible')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('mega_enabled')->default(false);
            $table->timestamps();
            $table->unique(['entity_type','entity_id'], 'menu_entity_unique');
            $table->index(['entity_type','is_visible','sort_order'], 'menu_visibility_order_idx');
        });
    }
    public function down(): void { Schema::connection('mysql')->dropIfExists('storefront_menu_settings'); }
};
