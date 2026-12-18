<?php

namespace App\Http\Controllers\Api;

use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VehicleController extends ApiController
{
    private function owned(Request $r, int $id): Vehicle
    {
        return $r->user()->vehicles()->findOrFail($id);
    }

    private function data(Request $r, ?Vehicle $v = null): array
    {
        foreach (['plate_number','engine_number','frame_number'] as $key) {
            if ($r->has($key)) $r->merge([$key=>strtoupper(preg_replace('/\s+/', '', (string) $r->input($key)))]);
        }
        $required = $v ? 'sometimes|required' : 'required';
        return $r->validate([
            'plate_number'=>[$required,'string','max:20',Rule::unique('vehicles')->ignore($v?->id)],
            'series'=>"$required|string|max:100",
            'model'=>"$required|string|max:150",
            'year'=>"$required|integer|min:1900|max:".(now()->year+1),
            'color'=>'nullable|string|max:100',
            'engine_number'=>[$required,'string','max:100',Rule::unique('vehicles')->ignore($v?->id)],
            'frame_number'=>[$required,'string','max:100',Rule::unique('vehicles')->ignore($v?->id)],
            'odometer'=>'sometimes|integer|min:0|max:2000000000',
        ]);
    }

    public function index(Request $r) { return $this->ok($r->user()->vehicles()->latest()->paginate($this->perPage($r))); }
    public function store(Request $r) { return $this->ok($r->user()->vehicles()->create($this->data($r)), 'Vehicle created', 201); }
    public function show(Request $r,int $id) { return $this->ok($this->owned($r,$id)); }
    public function update(Request $r,int $id) {
        $v=$this->owned($r,$id); $data=$this->data($r,$v);
        abort_if(isset($data['odometer']) && $data['odometer'] < $v->odometer,422,'Odometer cannot decrease.');
        $v->update($data); return $this->ok($v->fresh());
    }
    public function destroy(Request $r,int $id) {
        \Illuminate\Support\Facades\DB::transaction(function () use ($r,$id) {
            $v=$r->user()->vehicles()->lockForUpdate()->findOrFail($id);
            abort_if($v->bookings()->whereNotIn('status',['completed','cancelled'])->exists(),409,'Vehicle has an active booking.');
            $v->update(['is_active'=>false]);
            $v->delete();
        });
        return $this->ok(null,'Vehicle archived.');
    }
    public function history(Request $r,int $id) {
        $v=$r->user()->vehicles()->withTrashed()->findOrFail($id);
        return $this->ok($v->bookings()->whereHas('serviceRecord')->with(['branch','mechanic','serviceRecord.mechanic','bookingServices','invoice.items'])->latest()->paginate($this->perPage($r)));
    }
}
