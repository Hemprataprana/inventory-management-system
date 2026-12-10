<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'category_id',
        'name',
        'sku',
        'unit',
        'price',
        'reorder_level',
        'description',
        'image',
        'is_active'
    ];

    public function category()
    {
        return $this->belongsTo(Category::class);
    }
    public function warehouseStock()
    {
        return $this->hasOne(WarehouseStock::class);
    }
    public function storeStock()
    {
        return $this->hasMany(StoreStock::class);
    }
}
