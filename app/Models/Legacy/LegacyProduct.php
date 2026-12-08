<?php

namespace App\Models\Legacy;

use Illuminate\Database\Eloquent\Model;

class LegacyProduct extends Model
{
    protected $connection = 'mysql';

    protected $table = 'product';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $guarded = ['*'];

    public function variants()
    {
        return $this->hasMany(LegacyStock::class, 'product_id', 'id');
    }

    public function images()
    {
        return $this->hasMany(LegacyProductImage::class, 'product_id', 'id');
    }
}
