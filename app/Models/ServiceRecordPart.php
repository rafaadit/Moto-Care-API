<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ServiceRecordPart extends Model
{
    protected $fillable=['service_record_id','inventory_id','name','qty','unit_price','subtotal'];
    protected $casts=['qty'=>'integer','unit_price'=>'decimal:2','subtotal'=>'decimal:2'];
}
