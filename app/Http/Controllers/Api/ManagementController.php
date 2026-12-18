<?php

namespace App\Http\Controllers\Api;

use App\Models\{ActivityLog, Booking, BookingSlot, Branch, BranchService, Mechanic, Service, ServiceCategory, User, Vehicle, Payment, Invoice};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

class ManagementController extends ApiController
{
    // A fixed registry prevents arbitrary table/model selection.
    private const MASTER = [
        'branches'=>Branch::class, 'mechanics'=>Mechanic::class, 'service-categories'=>ServiceCategory::class,
        'services'=>Service::class, 'booking-slots'=>BookingSlot::class,
    ];

    private function query(Request $r,string $resource)
    {
        abort_unless(isset(self::MASTER[$resource]),404);
        $class=self::MASTER[$resource];
        $q=$class::query();
        if (in_array($resource,['mechanics','booking-slots'],true)) return $this->scopeBranch($q,$r->user());
        abort_unless($r->user()->hasRole('super-admin'),403);
        return $q;
    }

    private function rules(string $resource, bool $edit=false, ?int $id=null): array
    {
        $req=$edit?'sometimes|required':'required';
        return match($resource) {
            'branches'=>[
                'code'=>[$req,'string','max:20',Rule::unique('branches')->ignore($id)],
                'slug'=>[$edit?'sometimes|required':'nullable','alpha_dash','max:150',Rule::unique('branches')->ignore($id)],
                'name'=>"$req|string|max:255",'address'=>"$req|string|max:2000",'city'=>"$req|string|max:100",'province'=>"$req|string|max:100",
                'phone'=>'nullable|string|max:20','email'=>'nullable|email|max:254','latitude'=>'nullable|numeric|between:-90,90','longitude'=>'nullable|numeric|between:-180,180',
                'opening_time'=>"$req|date_format:H:i",'closing_time'=>"$req|date_format:H:i",'status'=>'sometimes|boolean',
            ],
            'mechanics'=>[
                'branch_id'=>$edit?'prohibited':'sometimes|integer',
                'employee_code'=>[$req,'string','max:100',Rule::unique('mechanics')->ignore($id)],
                'name'=>"$req|string|max:150",'phone'=>'nullable|string|max:20','specialization'=>'nullable|string|max:255','is_active'=>'sometimes|boolean',
            ],
            'service-categories'=>[
                'code'=>[$req,'string','max:40',Rule::unique('service_categories')->ignore($id)],
                'name'=>"$req|string|max:150",'description'=>'nullable|string|max:255','is_active'=>'sometimes|boolean',
            ],
            'services'=>[
                'service_category_id'=>"$req|integer|exists:service_categories,id",
                'code'=>[$req,'string','max:100',Rule::unique('services')->ignore($id)],
                'name'=>"$req|string|max:150",'description'=>'nullable|string|max:2000','estimated_duration'=>"$req|integer|min:1|max:1440",'base_price'=>"$req|numeric|min:0|max:99999999|decimal:0,2",'is_active'=>'sometimes|boolean',
            ],
            'booking-slots'=>[
                'branch_id'=>$edit?'prohibited':'sometimes|integer',
                'slot_date'=>"$req|date_format:Y-m-d|after_or_equal:today",
                'start_time'=>"$req|date_format:H:i",'end_time'=>"$req|date_format:H:i",
                'max_capacity'=>"$req|integer|min:1|max:100",'is_active'=>'sometimes|boolean',
            ],
            default=>[],
        };
    }

    private function validateBusiness(string $resource,array $data,$model=null): void
    {
        $all=[...($model?->getAttributes()??[]),...$data];
        if ($resource==='branches') abort_if(substr($all['opening_time'],0,5) >= substr($all['closing_time'],0,5),422,'Closing time must be after opening time.');
        if ($resource==='services') ServiceCategory::where('is_active',true)->findOrFail($all['service_category_id']);
        if ($resource==='booking-slots') {
            $branch=Branch::where('status',true)->lockForUpdate()->findOrFail($all['branch_id']);
            $date=substr($all['slot_date'],0,10);
            $s=substr($all['start_time'],0,5); $e=substr($all['end_time'],0,5);
            abort_if($s >= $e || $s < substr($branch->opening_time,0,5) || $e > substr($branch->closing_time,0,5),422,'Slot must be within operating hours.');
            abort_if($date.' '.$s <= now()->format('Y-m-d H:i'),422,'Slot is in the past.');
            abort_if($all['max_capacity'] < ($model?->current_capacity??0),409,'Capacity cannot be lower than reservations.');
            if ($model && $model->current_capacity>0) {
                abort_if($date!==$model->slot_date->toDateString() || $s!==substr($model->start_time,0,5) || $e!==substr($model->end_time,0,5),409,'Reserved slot time cannot be changed.');
            }
            abort_if(BookingSlot::where('branch_id',$all['branch_id'])->where('slot_date',$date)->where('start_time','<',$e)->where('end_time','>',$s)->when($model,fn($q)=>$q->where('id','!=',$model->id))->exists(),409,'Slot overlaps an existing slot.');
        }
    }

    public function index(Request $r,string $resource)
    {
        $q=$this->query($r,$resource);
        if (in_array($resource,['mechanics','booking-slots'],true) && $r->filled('branch_id')) $q->where('branch_id',$r->integer('branch_id'));
        return $this->ok($q->latest('id')->paginate($this->perPage($r)));
    }

    public function show(Request $r,string $resource,int $id) { return $this->ok($this->query($r,$resource)->findOrFail($id)); }

    public function store(Request $r,string $resource)
    {
        $q=$this->query($r,$resource);
        $data=$r->validate($this->rules($resource));
        if ($resource==='branches' && empty($data['slug'])) {
            $base=Str::slug($data['name']) ?: 'cabang';
            $data['slug']=Str::substr($base,0,141).'-'.Str::lower(Str::random(8));
        }
        if (in_array($resource,['mechanics','booking-slots'],true)) {
            $branchId=$r->user()->hasRole('super-admin')?($data['branch_id']??0):$r->user()->managed_branch_id;
            abort_unless($branchId,422,'branch_id required.');
            if (isset($data['branch_id'])) $this->assertBranch($r->user(),(int)$data['branch_id']);
            Branch::where('status',true)->findOrFail($branchId);
            $data['branch_id']=$branchId;
        }
        $model=DB::transaction(function() use ($r,$resource,$q,$data) {
            $this->validateBusiness($resource,$data);
            $model=$q->create($data);
            $this->audit($r,$resource,'create','Created #'.$model->id,$model->branch_id??($resource==='branches'?$model->id:null));
            return $model->fresh();
        },3);
        return $this->ok($model,'Created',201);
    }

    public function update(Request $r,string $resource,int $id)
    {
        $q=$this->query($r,$resource);
        $model=DB::transaction(function() use($r,$resource,$id,$q) {
            $model=$q->lockForUpdate()->findOrFail($id);
            $data=$r->validate($this->rules($resource,true,$id));
            $this->validateBusiness($resource,$data,$model);
            if ($resource==='mechanics' && isset($data['is_active']) && !$data['is_active']) abort_if($model->bookings()->whereNotIn('status',['completed','cancelled'])->exists(),409,'Mechanic has active assignments.');
            if ($resource==='branches' && isset($data['status']) && !$data['status']) abort_if($model->bookings()->whereNotIn('status',['completed','cancelled'])->exists(),409,'Branch has active bookings.');
            $model->update($data);
            $this->audit($r,$resource,'update','Updated #'.$id,$model->branch_id??($resource==='branches'?$model->id:null));
            return $model->fresh();
        },3);
        return $this->ok($model);
    }

    public function archive(Request $r,string $resource,int $id)
    {
        DB::transaction(function() use ($r,$resource,$id) {
            $m=$this->query($r,$resource)->lockForUpdate()->findOrFail($id);
            if (in_array($resource,['branches','mechanics'],true)) abort_if($m->bookings()->whereNotIn('status',['completed','cancelled'])->exists(),409,'Resource has active bookings.');
            if ($resource==='booking-slots') {
                abort_if($m->bookings()->whereNotIn('status',['completed','cancelled'])->exists(),409,'Slot has active bookings.');
                $m->update(['is_active'=>false]);
            } else {
                $m->update([($resource==='branches'?'status':'is_active')=>false]);
                $m->delete();
            }
            $this->audit($r,$resource,'archive','Archived #'.$id,$m->branch_id??($resource==='branches'?$m->id:null));
        });
        return $this->ok(null,'Archived.');
    }

    public function branchServices(Request $r,int $branch)
    {
        $this->assertBranch($r->user(),$branch);
        Branch::findOrFail($branch);
        return $this->ok(BranchService::where('branch_id',$branch)->with('service.category')->paginate($this->perPage($r)));
    }

    public function configureService(Request $r,int $branch,int $service)
    {
        $this->assertBranch($r->user(),$branch);
        Branch::where('status',true)->findOrFail($branch);
        Service::findOrFail($service);
        $data=$r->validate(['price'=>'required|numeric|min:0|max:99999999|decimal:0,2','duration_min'=>'required|integer|min:1|max:1440','is_active'=>'required|boolean']);
        $item=BranchService::updateOrCreate(['branch_id'=>$branch,'service_id'=>$service],$data);
        $this->audit($r,'branch-services','configure','Configured service #'.$service,$branch);
        return $this->ok($item->load('service'));
    }

    private function customersQuery(Request $r)
    {
        $q=User::whereHas('roles',fn($q)=>$q->where('name','customer')->where('guard_name','web'));
        if (!$r->user()->hasRole('super-admin')) {
            $branch=$r->user()->managed_branch_id;
            $q->whereHas('vehicles',fn($v)=>$v->withTrashed()->whereHas('bookings',fn($b)=>$b->where('branch_id',$branch)));
        }
        return $q->select('id','name','email','phone','status','created_at');
    }

    public function customers(Request $r)
    {
        return $this->ok($this->customersQuery($r)->when($r->filled('q'),fn($q)=>$q->where('name','like','%'.$r->q.'%'))->paginate($this->perPage($r)));
    }

    public function customer(Request $r,int $id)
    {
        $customer=$this->customersQuery($r)->findOrFail($id);
        $vehicles=Vehicle::withTrashed()->where('user_id',$id);
        if (!$r->user()->hasRole('super-admin')) $vehicles->whereHas('bookings',fn($q)=>$q->where('branch_id',$r->user()->managed_branch_id));
        return $this->ok(['customer'=>$customer,'vehicles'=>$vehicles->get()]);
    }

    public function vehicles(Request $r)
    {
        $q=Vehicle::withTrashed();
        if (!$r->user()->hasRole('super-admin')) $q->whereHas('bookings',fn($q)=>$q->where('branch_id',$r->user()->managed_branch_id));
        return $this->ok($q->with('user:id,name')->paginate($this->perPage($r)));
    }

    public function updateCustomer(Request $r,int $id)
    {
        abort_unless($r->user()->hasRole('super-admin'),403);
        $u=User::role('customer')->findOrFail($id);
        $data=$r->validate(['status'=>'required|boolean']);
        DB::transaction(function() use($u,$r,$data) {
            $u->forceFill($data)->save();
            if (!$data['status']) $u->tokens()->delete();
            $this->audit($r,'customers','update','Updated account status #'.$u->id);
        });
        return $this->ok($u->fresh());
    }

    public function admins(Request $r)
    {
        return $this->ok(User::role('branch-admin')->with('managedBranch')->paginate($this->perPage($r)));
    }

    public function createAdmin(Request $r)
    {
        $r->merge(['email'=>strtolower(trim((string)$r->input('email')))]);
        $data=$r->validate(['name'=>'required|string|max:150','email'=>'required|email|max:254|unique:users','phone'=>'required|string|max:20|unique:users','password'=>'required|string|min:10|max:72|confirmed','managed_branch_id'=>'required|integer']);
        Branch::where('status',true)->findOrFail($data['managed_branch_id']);
        $user=DB::transaction(function() use($data,$r) {
            $user=User::create([...$data,'email'=>strtolower($data['email'])]);
            $user->forceFill(['managed_branch_id'=>$data['managed_branch_id']])->save();
            $user->assignRole('branch-admin');
            $this->audit($r,'admins','create','Created admin #'.$user->id,(int)$user->managed_branch_id);
            return $user;
        });
        return $this->ok($user->load('managedBranch'),'Admin created',201);
    }

    public function updateAdmin(Request $r,int $id)
    {
        $user=User::role('branch-admin')->findOrFail($id);
        $data=$r->validate(['name'=>'sometimes|required|string|max:150','managed_branch_id'=>'sometimes|required|integer','status'=>'sometimes|boolean']);
        if(isset($data['managed_branch_id'])) Branch::where('status',true)->findOrFail($data['managed_branch_id']);
        DB::transaction(function() use($user,$data,$r) {
            $user->forceFill($data)->save();
            $user->tokens()->delete();
            $this->audit($r,'admins','update','Updated admin #'.$user->id,(int)$user->managed_branch_id);
        });
        return $this->ok($user->fresh('managedBranch'));
    }

    public function logs(Request $r) { return $this->ok($this->scopeBranch(ActivityLog::query(),$r->user())->latest()->paginate($this->perPage($r))); }

    public function dashboard(Request $r)
    {
        $data=$r->validate(['from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d|after_or_equal:from','branch_id'=>'nullable|integer','include_recent'=>'sometimes|boolean']);
        $from=$data['from']??now()->toDateString(); $to=$data['to']??$from;
        abort_if($from>$to,422,'Invalid date range.');
        $bookings=$this->scopeBranch(Booking::query(),$r->user())->when(isset($data['branch_id']),fn($q)=>$q->where('branch_id',$data['branch_id']))->whereHas('bookingSlot',fn($q)=>$q->whereBetween('slot_date',[$from,$to]));
        $payments=Payment::where('status','success')->whereBetween('paid_at',[$from.' 00:00:00',$to.' 23:59:59'])->whereHas('invoice.booking',fn($q)=>$this->scopeBranch($q,$r->user())->when(isset($data['branch_id']),fn($q)=>$q->where('branch_id',$data['branch_id'])));
        $customers=$this->customersQuery($r)->when(isset($data['branch_id']),fn($q)=>$q->whereHas('vehicles',fn($v)=>$v->withTrashed()->whereHas('bookings',fn($b)=>$b->where('branch_id',$data['branch_id']))));
        // One grouped query supplies all three booking summaries.
        $groups=(clone $bookings)->selectRaw('branch_id, status, count(*) as total')->groupBy('branch_id','status')->get();
        $byStatus=$groups->groupBy('status')->map(fn($rows)=>(int)$rows->sum('total'));
        $byBranch=$groups->groupBy('branch_id')->map(fn($rows,$branch)=>['branch_id'=>(int)$branch,'total'=>(int)$rows->sum('total')])->values();
        $result=['from'=>$from,'to'=>$to,'total_bookings'=>(int)$groups->sum('total'),'status_counts'=>$byStatus,'revenue'=>(string)$payments->sum('amount'),'bookings_by_branch'=>$byBranch,
            'total_customers'=>$customers->count(),'mechanics'=>$this->scopeBranch(Mechanic::query(),$r->user())->when(isset($data['branch_id']),fn($q)=>$q->where('branch_id',$data['branch_id']))->where('is_active',true)->count()];
        if ($r->boolean('include_recent')) {
            $result['recent_bookings']=(clone $bookings)->select('id','booking_code','vehicle_id','branch_id','booking_slot_id','mechanic_id','status')->with([
                'vehicle:id,series,model,plate_number', 'branch:id,name', 'bookingSlot:id,slot_date,start_time',
                'mechanic:id,name', 'invoice:id,booking_id,status',
            ])->latest('id')->limit(6)->get();
        }
        return $this->ok($result);
    }
}
