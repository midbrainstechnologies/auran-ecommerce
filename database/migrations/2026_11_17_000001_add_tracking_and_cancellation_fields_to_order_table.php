<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql';

    public function up(): void
    {
        $columns = [
            'tracking_courier' => fn (Blueprint $table) => $table->string('tracking_courier', 120)->nullable(),
            'tracking_number' => fn (Blueprint $table) => $table->string('tracking_number', 120)->nullable(),
            'tracking_url' => fn (Blueprint $table) => $table->string('tracking_url', 2048)->nullable(),
            'shipped_at' => fn (Blueprint $table) => $table->timestamp('shipped_at')->nullable(),
            'customer_cancel_reason' => fn (Blueprint $table) => $table->text('customer_cancel_reason')->nullable(),
            'cancelled_at' => fn (Blueprint $table) => $table->timestamp('cancelled_at')->nullable(),
            'refund_status' => fn (Blueprint $table) => $table->string('refund_status', 30)->nullable(),
        ];

        foreach ($columns as $name => $definition) {
            if (!Schema::connection($this->connection)->hasColumn('order_table', $name)) {
                Schema::connection($this->connection)->table('order_table', function (Blueprint $table) use ($definition) {
                    $definition($table);
                });
            }
        }
    }

    public function down(): void
    {
        $drop = [];
        foreach (['tracking_courier', 'tracking_number', 'tracking_url', 'shipped_at', 'customer_cancel_reason', 'cancelled_at', 'refund_status'] as $column) {
            if (Schema::connection($this->connection)->hasColumn('order_table', $column)) {
                $drop[] = $column;
            }
        }
        if ($drop) {
            Schema::connection($this->connection)->table('order_table', function (Blueprint $table) use ($drop) {
                $table->dropColumn($drop);
            });
        }
    }
};
