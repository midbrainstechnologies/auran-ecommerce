<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_table', function (Blueprint $table) {
            $table->string('shiprocket_order_id', 50)->nullable();
            $table->string('shiprocket_shipment_id', 50)->nullable();
            $table->string('shiprocket_awb_code', 100)->nullable();
            $table->string('shiprocket_courier_company_id', 50)->nullable();
            $table->string('shiprocket_courier_name', 150)->nullable();
            $table->string('shiprocket_status', 80)->nullable();
            $table->timestamp('shiprocket_synced_at')->nullable();
            $table->text('shiprocket_error')->nullable();

            $table->index('shiprocket_order_id');
        });
    }

    public function down(): void
    {
        Schema::table('order_table', function (Blueprint $table) {
            $table->dropIndex(['shiprocket_order_id']);

            $table->dropColumn([
                'shiprocket_order_id',
                'shiprocket_shipment_id',
                'shiprocket_awb_code',
                'shiprocket_courier_company_id',
                'shiprocket_courier_name',
                'shiprocket_status',
                'shiprocket_synced_at',
                'shiprocket_error',
            ]);
        });
    }
};
