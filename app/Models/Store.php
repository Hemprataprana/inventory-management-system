<?php

namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Store extends Model
{
    protected $fillable = ['name', 'code', 'address', 'phone', 'is_active'];

    public function users()
    {
        return $this->hasMany(User::class);
    }
    public function stock()
    {
        return $this->hasMany(StoreStock::class);
    }
    public function allocations()
    {
        return $this->hasMany(Allocation::class);
    }
}
