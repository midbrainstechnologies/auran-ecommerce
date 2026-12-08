<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    protected $connection='mysql';
    public function up(): void {
        if (Schema::connection('mysql')->hasTable('order_status_history')) return;
        Schema::connection('mysql')->create('order_status_history', function(Blueprint $table){
            $table->bigIncrements('id');
            $table->unsignedBigInteger('order_table_id')->index();
            $table->string('old_status',30)->nullable();
            $table->string('new_status',30);
            $table->text('note')->nullable();
            $table->unsignedBigInteger('admin_id')->nullable()->index();
            $table->timestamps();
        });
    }
    public function down(): void { Schema::connection('mysql')->dropIfExists('order_status_history'); }
};
