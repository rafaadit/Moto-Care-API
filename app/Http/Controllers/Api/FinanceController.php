<?php

namespace App\Http\Controllers\Api;

use App\Models\{Invoice,Payment,ServiceRecord};
use App\Repositories\BookingRepository;
use App\Services\PaymentService;
use Illuminate\Http\Request;

class FinanceController extends ApiController
{
    public function __construct(private BookingRepository $repository,private PaymentService $finance) {}
    private function invoices(Request $r) { return Invoice::whereIn('booking_id',$this->repository->visible($r->user())->select('id')); }
    public function index(Request $r) { return $this->ok($this->invoices($r)->with(['booking.branch','booking.vehicle','booking.bookingServices','items','payments'])->latest()->paginate($this->perPage($r))); }
    public function show(Request $r,int $id) { return $this->ok($this->invoices($r)->with(['booking.branch','booking.vehicle','booking.bookingServices','items','payments'])->findOrFail($id)); }
    public function records(Request $r) { return $this->ok(ServiceRecord::whereIn('booking_id',$this->repository->visible($r->user())->select('id'))->with(['booking.branch','booking.vehicle','mechanic','parts','booking.invoice.items'])->latest()->paginate($this->perPage($r))); }
    public function payments(Request $r) { return $this->ok(Payment::whereIn('invoice_id',$this->invoices($r)->select('id'))->with('invoice:id,invoice_number')->latest()->paginate($this->perPage($r))); }
    public function finish(Request $r,int $id) {
        $b=$this->repository->visible($r->user())->findOrFail($id);
        $data=$r->validate(['before_odometer'=>'required|integer|min:0|max:2000000000','after_odometer'=>'required|integer|gte:before_odometer|max:2000000000','diagnosis'=>'required|string|max:4000','work_notes'=>'nullable|string|max:4000','parts'=>'sometimes|array|max:50','parts.*.inventory_id'=>'required|integer|distinct','parts.*.qty'=>'required|integer|min:1|max:100','service_adjustments'=>'sometimes|array|max:20','service_adjustments.*.booking_service_id'=>'required|integer|distinct','service_adjustments.*.discount'=>'sometimes|numeric|min:0|max:99999999|decimal:0,2','service_adjustments.*.technician_notes'=>'nullable|string|max:1000']);
        return $this->ok($this->finance->finishWork($b,$r->user(),$data),'Service recorded and invoice issued.',201);
    }
    public function pay(Request $r,int $id) {
        $i=$this->invoices($r)->findOrFail($id);
        $data=$r->validate(['payment_method'=>'required|in:cash,transfer,qris,card','amount'=>'required|numeric|min:0.01|max:9999999999|decimal:0,2','reference_number'=>'required|string|max:150|unique:payments,reference_number']);
        return $this->ok($this->finance->recordPayment($i,$r->user(),$data),'Payment recorded.',201);
    }
}
