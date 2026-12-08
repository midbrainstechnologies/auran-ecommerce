<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql';

    public function up(): void
    {
        if (!Schema::connection('mysql')->hasColumn('address', 'is_default')) {
            Schema::connection('mysql')->table('address', function (Blueprint $table) {
                $table->boolean('is_default')->default(false)->after('status');
            });
        }
        // Existing customers keep their addresses; choose their most recently used active address as default.
        $db = \Illuminate\Support\Facades\DB::connection('mysql');
        $owners = $db->table('address')->where('status', '1')->select('user_id')->distinct()->pluck('user_id');
        foreach ($owners as $owner) {
            $id = $db->table('address')->where('user_id', $owner)->where('status', '1')->orderByDesc('id')->value('id');
            if ($id) $db->table('address')->where('id', $id)->update(['is_default' => 1]);
        }
    }

    public function down(): void
    {
        if (Schema::connection('mysql')->hasColumn('address', 'is_default')) {
            Schema::connection('mysql')->table('address', function (Blueprint $table) {
                $table->dropColumn('is_default');
            });
        }
    }
};
