<?php

namespace App\Repositories;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class BookingRepository
{
    public function visible(User $actor): Builder
    {
        $q=Booking::query();
        if ($actor->hasRole('super-admin')) return $q;
        if ($actor->hasRole('branch-admin') && $actor->managed_branch_id) return $q->where('branch_id',$actor->managed_branch_id);
        abort_unless($actor->hasRole('customer'),403);
        return $q->whereHas('vehicle',fn($v)=>$v->where('user_id',$actor->id));
    }
}
