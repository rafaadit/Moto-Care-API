<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Service extends Model
{
    use SoftDeletes;

    protected $fillable = ['service_category_id', 'code', 'name', 'description', 'estimated_duration', 'base_price', 'is_active'];

    protected function casts(): array
    {
        return ['estimated_duration' => 'integer', 'base_price' => 'decimal:2', 'is_active' => 'boolean'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }

    public function bookingServices(): HasMany
    {
        return $this->hasMany(BookingService::class);
    }

    public function branchServices(): HasMany
    {
        return $this->hasMany(BranchService::class);
    }
}
