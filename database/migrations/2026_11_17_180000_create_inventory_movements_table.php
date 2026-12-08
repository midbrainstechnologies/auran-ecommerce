<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    protected $connection='mysql';
    public function up(): void {
        if (Schema::connection('mysql')->hasTable('inventory_movements')) return;
        Schema::connection('mysql')->create('inventory_movements', function(Blueprint $table){
            $table->bigIncrements('id');
            $table->unsignedBigInteger('stock_id')->index();
            $table->unsignedBigInteger('product_id')->index();
            $table->string('movement_type',20);
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('before_quantity');
            $table->unsignedInteger('after_quantity');
            $table->string('reason',500);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }
    public function down(): void {
        Schema::connection('mysql')->dropIfExists('inventory_movements');
    }
};
