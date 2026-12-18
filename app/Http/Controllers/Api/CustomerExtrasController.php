<?php

namespace App\Http\Controllers\Api;

use App\Repositories\BookingRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerExtrasController extends ApiController
{
    public function notifications(Request $r) { return $this->ok($r->user()->customerNotifications()->latest()->paginate($this->perPage($r))); }
    public function read(Request $r,int $id) {
        $n=$r->user()->customerNotifications()->findOrFail($id);
        $n->update(['is_read'=>true,'read_at'=>now()]);
        return $this->ok($n);
    }
    public function readAll(Request $r) {
        $r->user()->customerNotifications()->where('is_read',false)->update(['is_read'=>true,'read_at'=>now()]);
        return $this->ok(null,'Notifications marked as read.');
    }
    public function review(Request $r,int $id,BookingRepository $repo) {
        $data=$r->validate(['rating'=>'required|integer|min:1|max:5','comment'=>'nullable|string|max:2000']);
        $review=DB::transaction(function() use($r,$id,$repo,$data) {
            $b=$repo->visible($r->user())->lockForUpdate()->findOrFail($id);
            abort_unless($b->status==='completed',409,'Only completed bookings can be reviewed.');
            abort_if($b->review()->exists(),409,'Booking already reviewed.');
            return $b->review()->create($data);
        });
        return $this->ok($review,'Review created',201);
    }
    public function reminders(Request $r) {
        $vehicles=$r->user()->vehicles()->where('is_active',true)->get();
        return $this->ok($vehicles->map(function($v) {
            $next=$v->last_service_at?->copy()->addMonthsNoOverflow(6);
            $last=$v->bookings()->whereHas('serviceRecord')->with('serviceRecord')->latest()->first()?->serviceRecord;
            $nextKm=$last?$last->after_odometer+4000:null;
            return ['vehicle_id'=>$v->id,'plate_number'=>$v->plate_number,'next_service_date'=>$next?->toDateString(),'next_odometer'=>$nextKm,'due'=>($next && $next->lte(now())) || ($nextKm && $v->odometer >= $nextKm),'basis'=>'Default reminder: 6 months or 4,000 km after recorded service. Adjust for manufacturer schedule.'];
        }));
    }
}
