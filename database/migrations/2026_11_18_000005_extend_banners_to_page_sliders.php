<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('homepage_banners', function (Blueprint $table) {
            $table->string('page_type', 20)->default('home')->after('image_path')->index();
            $table->unsignedBigInteger('category_id')->nullable()->after('page_type')->index();
            $table->unsignedBigInteger('subcategory_id')->nullable()->after('category_id')->index();
            $table->boolean('autoplay')->default(true)->after('is_active');
            $table->unsignedSmallInteger('interval_ms')->default(5000)->after('autoplay');
        });
    }
    public function down(): void {
        Schema::table('homepage_banners', function (Blueprint $table) {
            $table->dropColumn(['page_type','category_id','subcategory_id','autoplay','interval_ms']);
        });
    }
};
