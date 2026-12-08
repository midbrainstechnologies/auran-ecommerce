<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('mysql')->create('cart_recovery_carts', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->unique();
            $table->string('token', 64)->unique();
            $table->json('cart_payload');
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamp('consented_at')->nullable();
            $table->timestamp('reminder_sent_at')->nullable();
            $table->timestamp('recovered_at')->nullable();
            $table->timestamps();
            $table->index(['consented_at', 'reminder_sent_at', 'last_activity_at'], 'cart_recovery_due_idx');
        });
    }

    public function down(): void
    {
        Schema::connection('mysql')->dropIfExists('cart_recovery_carts');
    }
};
