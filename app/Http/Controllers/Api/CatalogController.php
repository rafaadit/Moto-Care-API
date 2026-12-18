<?php

namespace App\Http\Controllers\Api;

use App\Models\Branch;
use App\Models\BookingSlot;
use App\Models\BranchService;
use App\Models\Service;
use App\Models\ServiceCategory;
use Illuminate\Http\Request;

class CatalogController extends ApiController
{
    public function branches(Request $r)
    {
        return $this->ok(Branch::where('status',true)->withAvg('reviews','rating')->withCount('reviews')->when($r->user()->hasRole('branch-admin'),fn($q)=>$q->where('id',$r->user()->managed_branch_id))->when($r->filled('q'),fn($q)=>$q->where(fn($q)=>$q->where('name','like','%'.$r->q.'%')->orWhere('city','like','%'.$r->q.'%')))->orderBy('name')->paginate($this->perPage($r)));
    }
    public function branch(Request $r,int $id) { $this->catalogBranch($r,$id); return $this->ok(Branch::where('status',true)->withAvg('reviews','rating')->withCount('reviews')->findOrFail($id)); }
    private function catalogBranch(Request $r,int $id): void
    {
        if ($r->user()->hasRole('branch-admin')) $this->assertBranch($r->user(),$id);
    }
    public function categories(Request $r) { return $this->ok(ServiceCategory::where('is_active',true)->orderBy('name')->paginate($this->perPage($r))); }
    public function services(Request $r) { return $this->ok(Service::where('is_active',true)->whereHas('category',fn($q)=>$q->where('is_active',true))->with('category')->paginate($this->perPage($r))); }
    public function service(int $id) { return $this->ok(Service::where('is_active',true)->whereHas('category',fn($q)=>$q->where('is_active',true))->with('category')->findOrFail($id)); }
    public function branchServices(Request $r,int $id) {
        $this->catalogBranch($r,$id);
        Branch::where('status',true)->findOrFail($id);
        return $this->ok(BranchService::where('branch_id',$id)->where('is_active',true)->whereHas('service',fn($q)=>$q->where('is_active',true)->whereHas('category',fn($q)=>$q->where('is_active',true)))->with('service.category')->paginate($this->perPage($r)));
    }
    public function slots(Request $r,int $id) {
        $this->catalogBranch($r,$id);
        Branch::where('status',true)->findOrFail($id);
        $data=$r->validate(['date'=>'required|date_format:Y-m-d|after_or_equal:today']);
        $q=BookingSlot::where('branch_id',$id)->where('slot_date',$data['date'])->where('is_active',true)->whereColumn('current_capacity','<','max_capacity')->when($data['date']===now()->toDateString(),fn($q)=>$q->where('start_time','>',now()->format('H:i:s')));
        return $this->ok($q->orderBy('start_time')->get()->map(fn($s)=>[...$s->toArray(),'remaining_capacity'=>$s->max_capacity-$s->current_capacity]));
    }
}
