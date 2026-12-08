
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection('mysql');

        if (!$schema->hasColumn('order_table', 'razorpay_order_id')) {
            $schema->table('order_table', function (Blueprint $table) {
                $table->string('razorpay_order_id', 100)
                    ->nullable()
                    ->after('pay_id');
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection('mysql');

        if ($schema->hasColumn('order_table', 'razorpay_order_id')) {
            $schema->table('order_table', function (Blueprint $table) {
                $table->dropColumn('razorpay_order_id');
            });
        }
    }
};
