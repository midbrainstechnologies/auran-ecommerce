<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection('mysql');
        if ($schema->hasTable('sub_category') && !$schema->hasColumn('sub_category', 'home_cat')) {
            $schema->table('sub_category', function (Blueprint $table) {
                $table->tinyInteger('home_cat')->default(0)->after('status');
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection('mysql');
        if ($schema->hasTable('sub_category') && $schema->hasColumn('sub_category', 'home_cat')) {
            $schema->table('sub_category', function (Blueprint $table) {
                $table->dropColumn('home_cat');
            });
        }
    }
};
