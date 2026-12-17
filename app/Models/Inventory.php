<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Inventory extends Model
{
    protected $fillable=['branch_id','sparepart_id','stock','min_stock','selling_price'];
    protected $casts=['stock'=>'integer','min_stock'=>'integer','selling_price'=>'decimal:2'];
    public function sparepart() { return $this->belongsTo(Sparepart::class)->withTrashed(); }
    public function branch() { return $this->belongsTo(Branch::class)->withTrashed(); }
    public function transactions() { return $this->hasMany(InventoryTransaction::class); }
}
