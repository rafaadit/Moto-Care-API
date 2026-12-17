<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\{Booking, BookingSlot, Branch, BranchService, CustomerNotification, Mechanic, User, Vehicle, ActivityLog};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Carbon;

class BookingService
{
    public function create(User $user, array $data): Booking
    {
        return DB::transaction(function () use ($user,$data) {
            $vehicle=Vehicle::where('user_id',$user->id)->where('is_active',true)->lockForUpdate()->findOrFail($data['vehicle_id']);
            $branch=Branch::where('status',true)->lockForUpdate()->findOrFail($data['branch_id']);
            $slot=BookingSlot::where('branch_id',$branch->id)->where('is_active',true)->lockForUpdate()->findOrFail($data['booking_slot_id']);
            $start=Carbon::parse($slot->slot_date->toDateString().' '.$slot->start_time);
            abort_if($start->lte(now()),422,'Booking slot is in the past.');
            abort_if($slot->start_time < $branch->opening_time || $slot->end_time > $branch->closing_time,422,'Slot outside operating hours.');
            abort_if($slot->current_capacity >= $slot->max_capacity,409,'Booking slot is full.');
            abort_if($vehicle->bookings()->whereNotIn('status',['completed','cancelled'])->exists(),409,'Vehicle already has an active booking.');
            $ids=array_column($data['services'],'service_id');
            $catalog=BranchService::where('branch_id',$branch->id)->where('is_active',true)->whereIn('service_id',$ids)->whereHas('service',fn($q)=>$q->where('is_active',true)->whereHas('category',fn($q)=>$q->where('is_active',true)))->with('service')->get()->keyBy('service_id');
            abort_unless($catalog->count()===count($ids),422,'A selected service is not available at this branch.');
            $duration=0;
            foreach($data['services'] as $item) $duration+=$catalog[$item['service_id']]->duration_min*($item['qty']??1);
            $end=Carbon::parse($slot->slot_date->toDateString().' '.$slot->end_time);
            abort_if($duration > $start->diffInMinutes($end),422,'Selected services exceed slot duration.');
            $b=Booking::create(['booking_code'=>'MC-'.now()->format('Ymd').'-'.Str::upper(Str::random(10)),'vehicle_id'=>$vehicle->id,'branch_id'=>$branch->id,'booking_slot_id'=>$slot->id,'status'=>'pending','notes'=>$data['notes']??null]);
            foreach($data['services'] as $item) {
                $s=$catalog[$item['service_id']]; $qty=$item['qty']??1;
                $b->bookingServices()->create(['service_id'=>$s->service_id,'service_name'=>$s->service->name,'price'=>$s->price,'qty'=>$qty,'subtotal'=>Money::format(Money::cents($s->price)*$qty)]);
            }
            $slot->increment('current_capacity');
            $this->event($b,$user,'Booking created.');
            return $b->load(['branch','vehicle','bookingSlot','bookingServices','histories']);
        }, 3);
    }

    public function event(Booking $b, User $actor, string $description): void
    {
        $b->histories()->create(['created_by'=>$actor->id,'status'=>$b->status,'description'=>$description]);
        CustomerNotification::create(['user_id'=>$b->vehicle()->firstOrFail()->user_id,'booking_id'=>$b->id,'title'=>'Booking '.$b->booking_code,'message'=>$description]);
        ActivityLog::create(['user_id'=>$actor->id,'branch_id'=>$b->branch_id,'module'=>'booking','action'=>$b->status,'description'=>$b->booking_code.': '.$description]);
    }

    public function transition(Booking $booking, User $actor, string $next, ?string $reason=null): Booking
    {
        return DB::transaction(function () use ($booking,$actor,$next,$reason) {
            $b=Booking::lockForUpdate()->findOrFail($booking->id);
            $old=BookingStatus::from($b->status);
            abort_unless($old->allows(BookingStatus::from($next)),409,'Invalid booking transition.');
            if ($actor->hasRole('customer')) abort_unless($next==='cancelled' && in_array($old,[BookingStatus::Pending,BookingStatus::Confirmed],true) && $b->vehicle->user_id===$actor->id,403);
            if ($next==='in_progress') {
                abort_unless($b->mechanic_id,422,'Assign a mechanic first.');
                Mechanic::where('branch_id',$b->branch_id)->where('is_active',true)->lockForUpdate()->findOrFail($b->mechanic_id);
                abort_if(Booking::where('mechanic_id',$b->mechanic_id)->where('status','in_progress')->whereDoesntHave('serviceRecord',fn($q)=>$q->whereNotNull('finished_at'))->where('id','!=',$b->id)->exists(),409,'Mechanic is busy.');
            }
            if ($next==='completed') {
                abort_unless($b->serviceRecord()->whereNotNull('finished_at')->exists() && $b->invoice()->where('status','paid')->exists(),409,'Completed service record and paid invoice required.');
            }
            if ($next==='cancelled') {
                $slot=BookingSlot::lockForUpdate()->findOrFail($b->booking_slot_id);
                if ($slot->current_capacity>0) $slot->decrement('current_capacity');
            }
            $b->update(['status'=>$next]);
            $this->event($b,$actor,$reason ?: 'Status changed to '.$next.'.');
            return $b->fresh(['histories','bookingSlot']);
        },3);
    }

    public function assign(Booking $booking, User $actor, int $mechanicId): Booking
    {
        return DB::transaction(function () use ($booking,$actor,$mechanicId) {
            $b=Booking::lockForUpdate()->findOrFail($booking->id);
            abort_unless(in_array($b->status,['confirmed','waiting'],true),409,'Booking cannot be assigned now.');
            $m=Mechanic::where('branch_id',$b->branch_id)->where('is_active',true)->lockForUpdate()->findOrFail($mechanicId);
            $slot=$b->bookingSlot;
            abort_if(Booking::where('mechanic_id',$m->id)->whereNotIn('status',['completed','cancelled'])->where('id','!=',$b->id)->whereHas('bookingSlot',fn($q)=>$q->where('slot_date',$slot->slot_date->toDateString())->where('start_time','<',$slot->end_time)->where('end_time','>',$slot->start_time))->exists(),409,'Mechanic already assigned in this time range.');
            $b->update(['mechanic_id'=>$m->id]);
            $this->event($b,$actor,'Mechanic assigned.');
            return $b->fresh(['mechanic','histories']);
        },3);
    }

    public function reschedule(Booking $booking, User $actor, int $slotId): Booking
    {
        return DB::transaction(function () use ($booking,$actor,$slotId) {
            $b=Booking::lockForUpdate()->findOrFail($booking->id);
            abort_unless(in_array($b->status,['pending','confirmed'],true),409,'Booking cannot be rescheduled now.');
            if ($b->booking_slot_id===$slotId) return $b;
            $slots=BookingSlot::whereIn('id',[$b->booking_slot_id,$slotId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $old=$slots->get($b->booking_slot_id); $new=$slots->get($slotId);
            abort_unless($new && $new->branch_id===$b->branch_id && $new->is_active,422,'Invalid new slot.');
            $branch=Branch::where('status',true)->findOrFail($b->branch_id);
            $start=Carbon::parse($new->slot_date->toDateString().' '.$new->start_time);
            $end=Carbon::parse($new->slot_date->toDateString().' '.$new->end_time);
            $duration=$b->bookingServices()->with('service')->get()->sum(function ($item) use ($b) {
                $configured=BranchService::where('branch_id',$b->branch_id)->where('service_id',$item->service_id)->first();
                return ($configured?->duration_min ?? $item->service->estimated_duration)*$item->qty;
            });
            abort_if($start->lte(now()) || $new->start_time<$branch->opening_time || $new->end_time>$branch->closing_time || $duration>$start->diffInMinutes($end),422,'New slot is unsuitable.');
            abort_if($new->current_capacity >= $new->max_capacity,409,'New slot unavailable.');
            if ($old->current_capacity>0) $old->decrement('current_capacity');
            $new->increment('current_capacity');
            $b->update(['booking_slot_id'=>$new->id,'mechanic_id'=>null]);
            $this->event($b,$actor,'Booking rescheduled; mechanic assignment cleared.');
            return $b->fresh(['bookingSlot','histories']);
        },3);
    }
}
