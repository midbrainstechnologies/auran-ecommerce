<?php

namespace App\Models\Legacy;

use Illuminate\Database\Eloquent\Model;

class LegacyProductImage extends Model
{
    protected $connection = 'mysql';

    protected $table = 'product_image';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $guarded = ['*'];
}
