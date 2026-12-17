<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceRecord extends Model
{
    protected $fillable = ['booking_id', 'mechanic_id', 'before_odometer', 'after_odometer', 'diagnosis', 'work_notes', 'started_at', 'finished_at'];

    protected function casts(): array
    {
        return ['before_odometer' => 'integer', 'after_odometer' => 'integer', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function mechanic(): BelongsTo
    {
        return $this->belongsTo(Mechanic::class)->withTrashed();
    }
    public function parts(): HasMany
    {
        return $this->hasMany(ServiceRecordPart::class);
    }
}
