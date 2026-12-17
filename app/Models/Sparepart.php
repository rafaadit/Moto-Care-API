<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Sparepart extends Model
{
    use SoftDeletes;
    protected $fillable=['code','name','is_active'];
    protected $casts=['is_active'=>'boolean'];
    public function inventories() { return $this->hasMany(Inventory::class); }
}
