
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection('mysql');

        if (!$schema->hasTable('firebase_customer_links')) {
            $schema->create('firebase_customer_links', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('firebase_uid', 128)->unique();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('email', 190)->nullable()->index();
                $table->string('provider', 40)->default('firebase');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // Intentionally do not drop this table.
        // It may have existed before this migration was recorded.
    }
};
