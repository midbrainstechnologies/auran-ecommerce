<?php

namespace App\Models\Legacy;

use Illuminate\Database\Eloquent\Model;

class LegacyStock extends Model
{
    protected $connection = 'mysql';

    protected $table = 'stock_table';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $guarded = ['*'];
}
