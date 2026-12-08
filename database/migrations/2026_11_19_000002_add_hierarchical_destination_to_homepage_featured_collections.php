<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('homepage_featured_collections', function (Blueprint $table) {
            $table->string('destination_type', 24)->default('category')->after('image_path');
            $table->unsignedBigInteger('subcategory_id')->nullable()->after('category_id')->index();
            $table->unsignedBigInteger('child_category_id')->nullable()->after('subcategory_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('homepage_featured_collections', function (Blueprint $table) {
            $table->dropIndex(['subcategory_id']);
            $table->dropIndex(['child_category_id']);
            $table->dropColumn(['destination_type', 'subcategory_id', 'child_category_id']);
        });
    }
};
