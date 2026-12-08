<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql';

    public function up(): void
    {
        if (!Schema::connection('mysql')->hasColumn('homepage_sections', 'description')) {
            Schema::connection('mysql')->table('homepage_sections', function (Blueprint $table) {
                $table->string('description', 255)->nullable()->after('title');
            });
        }
    }

    public function down(): void
    {
        if (Schema::connection('mysql')->hasColumn('homepage_sections', 'description')) {
            Schema::connection('mysql')->table('homepage_sections', function (Blueprint $table) {
                $table->dropColumn('description');
            });
        }
    }
};
