<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingService extends Model
{
    protected $fillable = ['booking_id', 'service_id', 'price', 'qty', 'subtotal', 'service_name', 'discount', 'technician_notes'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'subtotal' => 'decimal:2', 'discount' => 'decimal:2', 'qty' => 'integer'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class)->withTrashed();
    }
}
