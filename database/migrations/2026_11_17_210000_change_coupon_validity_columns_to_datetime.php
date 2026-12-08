<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql';

    public function up(): void
    {
        if (!Schema::connection('mysql')->hasTable('coupons')) return;

        $schema = Schema::connection('mysql');
        if ($schema->getColumnType('coupons', 'starts_at') === 'datetime' && $schema->getColumnType('coupons', 'expires_at') === 'datetime') return;

        $schema->table('coupons', function (Blueprint $table) {
            $table->dateTime('starts_at')->nullable()->default(null)->change();
            $table->dateTime('expires_at')->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        // Intentionally no-op: converting arbitrary future DATETIME values back
        // to TIMESTAMP can overflow MariaDB's supported TIMESTAMP range.
    }
};
