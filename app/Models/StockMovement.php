<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    protected $fillable = [
        'product_id',
        'store_id',
        'type',
        'quantity',
        'reference_type',
        'reference_id',
        'created_by',
        'note'
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
    public function store()
    {
        return $this->belongsTo(Store::class);
    }
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
