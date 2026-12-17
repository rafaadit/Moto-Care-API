<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vehicle extends Model
{
    use SoftDeletes;

    protected $fillable = ['user_id', 'plate_number', 'series', 'model', 'year', 'color', 'engine_number', 'frame_number', 'odometer', 'last_service_at', 'is_active'];

    protected function casts(): array
    {
        return ['year' => 'integer', 'odometer' => 'integer', 'last_service_at' => 'date:Y-m-d', 'is_active' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
