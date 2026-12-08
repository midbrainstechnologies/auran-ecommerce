<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql';

    public function up(): void
    {
        $schema = Schema::connection('mysql');

        if (!$schema->hasColumn('product', 'is_featured')) {
            $schema->table('product', function (Blueprint $table) {
                $table->boolean('is_featured')->default(false)->after('home_cat');
            });
        }

        if (!$schema->hasColumn('product', 'featured_order')) {
            $schema->table('product', function (Blueprint $table) {
                $table->unsignedInteger('featured_order')->default(0)->after('is_featured');
            });
        }

        if (!$schema->hasColumn('product', 'is_bestseller')) {
            $schema->table('product', function (Blueprint $table) {
                $table->boolean('is_bestseller')->default(false)->after('featured_order');
            });
        }

        if (!$schema->hasColumn('product', 'is_new')) {
            $schema->table('product', function (Blueprint $table) {
                $table->boolean('is_new')->default(false)->after('is_bestseller');
            });
        }
    }

    public function down(): void
    {
        // Intentionally retain merchandising data on rollback.
        // Drop these columns manually only if you are certain they are unused.
    }
};
