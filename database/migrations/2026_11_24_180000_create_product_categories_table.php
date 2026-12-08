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
        if (!$schema->hasTable('product_categories')) {
            $schema->create('product_categories', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('category_id');
                $table->timestamps();
                $table->unique(['product_id', 'category_id'], 'product_category_unique');
                $table->index('category_id', 'product_category_category_idx');
            });
        }

        $db = DB::connection('mysql');
        $db->table('product')->select(['id', 'catagory_id'])->orderBy('id')->chunk(500, function ($products) use ($db) {
            $rows = [];
            foreach ($products as $product) {
                $categoryId = (int) $product->catagory_id;
                if ($categoryId > 0) $rows[] = ['product_id' => (int) $product->id, 'category_id' => $categoryId, 'created_at' => now(), 'updated_at' => now()];
            }
            if ($rows) $db->table('product_categories')->insertOrIgnore($rows);
        });

        // Also preserve all main categories implied by existing multi-subcategory assignments.
        $db->table('product_sub_categories as psc')->join('sub_category as sc', 'sc.id', '=', 'psc.sub_category_id')
            ->select(['psc.product_id', 'sc.cat_id'])->get()->chunk(500)->each(function ($rows) use ($db) {
                $insert = [];
                foreach ($rows as $row) {
                    $categoryId = (int) $row->cat_id;
                    if ($categoryId > 0) $insert[] = ['product_id' => (int) $row->product_id, 'category_id' => $categoryId, 'created_at' => now(), 'updated_at' => now()];
                }
                if ($insert) $db->table('product_categories')->insertOrIgnore($insert);
            });
    }

    public function down(): void
    {
        // Keep category assignments to prevent losing product categorisation.
    }
};
