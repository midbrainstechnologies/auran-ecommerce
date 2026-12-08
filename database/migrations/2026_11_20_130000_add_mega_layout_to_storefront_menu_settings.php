<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::connection('mysql')->hasColumn('storefront_menu_settings', 'mega_layout')) {
            Schema::connection('mysql')->table('storefront_menu_settings', function (Blueprint $table) {
                $table->string('mega_layout', 8)->default('auto')->after('mega_enabled');
            });
        }
    }

    public function down(): void
    {
        if (Schema::connection('mysql')->hasColumn('storefront_menu_settings', 'mega_layout')) {
            Schema::connection('mysql')->table('storefront_menu_settings', function (Blueprint $table) {
                $table->dropColumn('mega_layout');
            });
        }
    }
};
