<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql';

    public function up(): void
    {
        $schema = Schema::connection('mysql');
        if (!$schema->hasTable('product_sub_categories')) {
            $schema->create('product_sub_categories', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('sub_category_id');
                $table->timestamps();
                $table->unique(['product_id', 'sub_category_id'], 'psc_product_subcategory_unique');
                $table->index('sub_category_id', 'psc_subcategory_index');
            });
        }

        // Preserve every existing product's current subcategory assignment.
        DB::connection('mysql')->table('product')
            ->select(['id', 'sub_catagory_id'])
            ->whereNotNull('sub_catagory_id')
            ->whereNotIn('sub_catagory_id', ['', '0'])
            ->orderBy('id')
            ->chunk(500, function ($products) {
                $rows = [];
                foreach ($products as $product) {
                    $subcategoryId = (int) $product->sub_catagory_id;
                    if ($subcategoryId > 0) {
                        $rows[] = [
                            'product_id' => (int) $product->id,
                            'sub_category_id' => $subcategoryId,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ];
                    }
                }
                if ($rows) DB::connection('mysql')->table('product_sub_categories')->insertOrIgnore($rows);
            });
    }

    public function down(): void
    {
        // Keep the mapping table and assignments to avoid losing catalogue relationships.
    }
};
