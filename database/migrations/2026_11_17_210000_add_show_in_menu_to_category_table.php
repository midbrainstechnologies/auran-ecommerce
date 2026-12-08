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

        if (!$schema->hasColumn('category', 'show_in_menu')) {
            $schema->table('category', function (Blueprint $table) {
                $table->boolean('show_in_menu')->default(false)->after('home_cat');
            });
        }
    }

    public function down(): void
    {
        // Retain storefront menu settings on rollback.
    }
};
