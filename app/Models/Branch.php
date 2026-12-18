<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Branch extends Model
{
    use SoftDeletes;

    protected $fillable = ['code', 'name', 'address', 'city', 'province', 'slug', 'phone', 'email', 'latitude', 'longitude', 'opening_time', 'closing_time', 'status'];

    protected function casts(): array
    {
        return ['status' => 'boolean', 'latitude' => 'decimal:8', 'longitude' => 'decimal:8'];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'managed_branch_id');
    }

    public function mechanics(): HasMany
    {
        return $this->hasMany(Mechanic::class);
    }

    public function bookingSlots(): HasMany
    {
        return $this->hasMany(BookingSlot::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function branchServices(): HasMany
    {
        return $this->hasMany(BranchService::class);
    }
    public function reviews(): \Illuminate\Database\Eloquent\Relations\HasManyThrough
    {
        return $this->hasManyThrough(Review::class, Booking::class);
    }
}
