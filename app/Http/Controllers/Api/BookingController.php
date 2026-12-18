<?php

namespace App\Http\Controllers\Api;

use App\Models\Booking;
use App\Repositories\BookingRepository;
use App\Services\BookingService;
use Illuminate\Http\Request;

class BookingController extends ApiController
{
    public function __construct(private BookingRepository $repository, private BookingService $bookings) {}
    private function find(Request $r,int $id): Booking { return $this->repository->visible($r->user())->findOrFail($id); }
    public function index(Request $r) {
        $data=$r->validate(['status'=>'nullable|in:pending,confirmed,waiting,in_progress,completed,cancelled','branch_id'=>'nullable|integer','from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d|after_or_equal:from']);
        return $this->ok($this->repository->visible($r->user())->when(isset($data['status']),fn($q)=>$q->where('status',$data['status']))->when(isset($data['branch_id']),fn($q)=>$q->where('branch_id',$data['branch_id']))->when(isset($data['from']),fn($q)=>$q->whereHas('bookingSlot',fn($s)=>$s->where('slot_date','>=',$data['from'])))->when(isset($data['to']),fn($q)=>$q->whereHas('bookingSlot',fn($s)=>$s->where('slot_date','<=',$data['to'])))->with(['vehicle','branch','bookingSlot','mechanic','invoice','bookingServices','review'])->latest()->paginate($this->perPage($r)));
    }
    public function show(Request $r,int $id) {
        return $this->ok($this->find($r,$id)->load(['vehicle','branch','bookingSlot','mechanic','bookingServices','histories','serviceRecord.parts','invoice.items','invoice.payments','review']));
    }
    public function store(Request $r) {
        $data=$r->validate(['vehicle_id'=>'required|integer','branch_id'=>'required|integer','booking_slot_id'=>'required|integer','notes'=>'nullable|string|max:1000','services'=>'required|array|min:1|max:20','services.*.service_id'=>'required|integer|distinct','services.*.qty'=>'sometimes|integer|min:1|max:10']);
        return $this->ok($this->bookings->create($r->user(),$data),'Booking created',201);
    }
    public function cancel(Request $r,int $id) {
        $data=$r->validate(['reason'=>'nullable|string|max:500']);
        return $this->ok($this->bookings->transition($this->find($r,$id),$r->user(),'cancelled',$data['reason']??null),'Booking cancelled');
    }
    public function status(Request $r,int $id) {
        $data=$r->validate(['status'=>'required|in:confirmed,waiting,in_progress,cancelled','reason'=>'nullable|string|max:500']);
        return $this->ok($this->bookings->transition($this->find($r,$id),$r->user(),$data['status'],$data['reason']??null));
    }
    public function assign(Request $r,int $id) {
        $data=$r->validate(['mechanic_id'=>'required|integer']);
        return $this->ok($this->bookings->assign($this->find($r,$id),$r->user(),$data['mechanic_id']));
    }
    public function reschedule(Request $r,int $id) {
        $data=$r->validate(['booking_slot_id'=>'required|integer']);
        return $this->ok($this->bookings->reschedule($this->find($r,$id),$r->user(),$data['booking_slot_id']));
    }
    public function histories(Request $r,int $id) { return $this->ok($this->find($r,$id)->histories()->orderBy('id')->get()); }
}
