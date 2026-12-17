<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BookingSlot extends Model
{
    protected $fillable = ['branch_id', 'slot_date', 'start_time', 'end_time', 'max_capacity', 'current_capacity', 'is_active'];

    protected function casts(): array
    {
        return ['slot_date' => 'date:Y-m-d', 'max_capacity' => 'integer', 'current_capacity' => 'integer', 'is_active' => 'boolean'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
