<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class InventoryTransaction extends Model
{
    protected $fillable=['inventory_id','user_id','booking_id','quantity_delta','reason'];
    public function inventory() { return $this->belongsTo(Inventory::class); }
}
