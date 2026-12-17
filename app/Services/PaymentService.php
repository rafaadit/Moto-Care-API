<?php

namespace App\Services;

use App\Models\{Booking, Invoice, Payment, User, Vehicle, Inventory};
use Illuminate\Support\Facades\DB;

class PaymentService
{
    public function __construct(private BookingService $bookingService) {}

    public function finishWork(Booking $booking, User $actor, array $data): Booking
    {
        return DB::transaction(function() use($booking,$actor,$data) {
            $b=Booking::lockForUpdate()->findOrFail($booking->id);
            abort_unless($b->status==='in_progress' && $b->mechanic_id,409,'Booking must be in progress and assigned.');
            abort_if($b->serviceRecord()->exists(),409,'Service record already exists.');
            $vehicle=Vehicle::withTrashed()->lockForUpdate()->findOrFail($b->vehicle_id);
            abort_if($data['before_odometer']<$vehicle->odometer,422,'Before odometer cannot be lower than recorded odometer.');
            $record=$b->serviceRecord()->create([...\Illuminate\Support\Arr::except($data,['parts','service_adjustments']),'mechanic_id'=>$b->mechanic_id,'started_at'=>$b->histories()->where('status','in_progress')->min('created_at'),'finished_at'=>now()]);
            $vehicle->update(['odometer'=>$data['after_odometer'],'last_service_at'=>now()->toDateString()]);
            $sum=0;
            $discountTotal=0;
            $items=[];
            $adjustments=collect($data['service_adjustments']??[])->keyBy('booking_service_id');
            abort_if($adjustments->keys()->diff($b->bookingServices()->pluck('id'))->isNotEmpty(),422,'Unknown booking service adjustment.');
            foreach($b->bookingServices()->with('service')->get() as $item) {
                $amount=Money::cents($item->price)*$item->qty;
                $adjustment=$adjustments->get($item->id,[]);
                $discount=Money::cents($adjustment['discount']??$item->discount??0);
                abort_if($discount<0 || $discount>$amount,422,'Discount cannot exceed service subtotal.');
                $item->update(['discount'=>Money::format($discount),'technician_notes'=>$adjustment['technician_notes']??$item->technician_notes]);
                $discountTotal+=$discount;
                $sum+=$amount;
                $items[]=['description'=>$item->service_name??$item->service->name,'qty'=>$item->qty,'unit_price'=>$item->price,'subtotal'=>Money::format($amount)];
            }
            $parts=$data['parts']??[];
            usort($parts,fn($a,$b)=>$a['inventory_id']<=>$b['inventory_id']);
            foreach($parts as $part) {
                $inv=Inventory::where('branch_id',$b->branch_id)->whereHas('sparepart',fn($q)=>$q->where('is_active',true)->whereNull('deleted_at'))->with('sparepart')->lockForUpdate()->findOrFail($part['inventory_id']);
                abort_if($inv->stock<$part['qty'],409,'Insufficient sparepart stock.');
                $line=Money::cents($inv->selling_price)*$part['qty'];
                $sum+=$line;
                $record->parts()->create(['inventory_id'=>$inv->id,'name'=>$inv->sparepart->name,'qty'=>$part['qty'],'unit_price'=>$inv->selling_price,'subtotal'=>Money::format($line)]);
                $inv->decrement('stock',$part['qty']);
                $inv->transactions()->create(['user_id'=>$actor->id,'booking_id'=>$b->id,'quantity_delta'=>-$part['qty'],'reason'=>'service']);
                $items[]=['description'=>$inv->sparepart->name,'qty'=>$part['qty'],'unit_price'=>$inv->selling_price,'subtotal'=>Money::format($line)];
            }
            abort_if($sum>999999999999,422,'Invoice total exceeds supported maximum.');
            $net=$sum-$discountTotal;
            $invoice=$b->invoice()->create(['invoice_number'=>'INV-'.$b->booking_code,'subtotal'=>Money::format($sum),'discount'=>Money::format($discountTotal),'grand_total'=>Money::format($net),'status'=>$net===0?'paid':'unpaid','issued_at'=>now()]);
            $invoice->items()->createMany($items);
            $this->bookingService->event($b,$actor,'Service finished. Invoice issued.');
            if ($net===0) $this->bookingService->transition($b,$actor,'completed','Zero-balance invoice; booking completed.');
            return $b->fresh(['serviceRecord.parts','invoice.items','histories']);
        },3);
    }

    public function recordPayment(Invoice $invoice, User $actor, array $data): Invoice
    {
        return DB::transaction(function() use($invoice,$actor,$data) {
            $b=Booking::lockForUpdate()->findOrFail($invoice->booking_id);
            $i=Invoice::lockForUpdate()->findOrFail($invoice->id);
            abort_unless($b->status==='in_progress' && $i->status==='unpaid',409,'Invoice is not payable.');
            $balance=Money::cents($i->grand_total)-Money::cents($i->payments()->where('status','success')->sum('amount'));
            $amount=Money::cents($data['amount']);
            abort_if($amount<=0 || $amount>$balance,422,'Payment exceeds remaining balance or is invalid.');
            if ($data['payment_method']!=='cash') abort_unless(!empty($data['reference_number']),422,'Payment reference required.');
            $i->payments()->create([...$data,'status'=>'success','recorded_by'=>$actor->id,'paid_at'=>now()]);
            if ($amount===$balance) {
                $i->update(['status'=>'paid']);
                $this->bookingService->transition($b,$actor,'completed','Payment complete.');
            } else $this->bookingService->event($b,$actor,'Partial payment recorded.');
            return $i->fresh(['items','payments','booking']);
        },3);
    }
}
