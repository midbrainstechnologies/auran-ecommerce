<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql';

    public function up(): void
    {
        if (!Schema::connection('mysql')->hasColumn('address', 'email')) {
            Schema::connection('mysql')->table('address', function (Blueprint $table) {
                $table->string('email', 190)->nullable()->after('mobile');
            });
        }
    }

    public function down(): void
    {
        if (Schema::connection('mysql')->hasColumn('address', 'email')) {
            Schema::connection('mysql')->table('address', function (Blueprint $table) {
                $table->dropColumn('email');
            });
        }
    }
};
