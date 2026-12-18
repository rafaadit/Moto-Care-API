<?php
namespace App\Http\Controllers\Api;

use App\Models\{Branch,Inventory,InventoryTransaction,Sparepart};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class InventoryController extends ApiController
{
    public function parts(Request $r) { return $this->ok(Sparepart::query()->when(!$r->user()->hasRole('super-admin'),fn($q)=>$q->where('is_active',true))->paginate($this->perPage($r))); }
    public function createPart(Request $r) {
        $data=$r->validate(['code'=>'required|string|max:50|unique:spareparts','name'=>'required|string|max:255']);
        return $this->ok(Sparepart::create($data),'Sparepart created',201);
    }
    public function updatePart(Request $r,int $id) {
        $p=Sparepart::findOrFail($id);
        $data=$r->validate(['code'=>['sometimes','required','string','max:50',Rule::unique('spareparts')->ignore($id)],'name'=>'sometimes|required|string|max:255','is_active'=>'sometimes|boolean']);
        $p->update($data);
        return $this->ok($p->fresh());
    }
    private function query(Request $r) { return $this->scopeBranch(Inventory::query(),$r->user()); }
    public function index(Request $r) { return $this->ok($this->query($r)->when($r->filled('branch_id'),fn($q)=>$q->where('branch_id',$r->integer('branch_id')))->with(['sparepart','branch'])->paginate($this->perPage($r))); }
    public function configure(Request $r,int $branch,int $part) {
        $this->assertBranch($r->user(),$branch);
        Branch::where('status',true)->findOrFail($branch);
        Sparepart::where('is_active',true)->findOrFail($part);
        $data=$r->validate(['min_stock'=>'required|integer|min:0|max:1000000','selling_price'=>'required|numeric|min:0|max:99999999|decimal:0,2']);
        $i=Inventory::updateOrCreate(['branch_id'=>$branch,'sparepart_id'=>$part],$data);
        return $this->ok($i);
    }
    public function adjust(Request $r,int $id) {
        $data=$r->validate(['quantity_delta'=>'required|integer|not_in:0|min:-1000000|max:1000000','reason'=>'required|string|max:255']);
        $i=DB::transaction(function() use($r,$id,$data) {
            $i=$this->query($r)->lockForUpdate()->findOrFail($id);
            abort_if($i->stock+$data['quantity_delta']<0 || $i->stock+$data['quantity_delta']>2000000000,409,'Invalid resulting stock.');
            $i->increment('stock',$data['quantity_delta']);
            $i->transactions()->create([...$data,'user_id'=>$r->user()->id]);
            $this->audit($r,'inventory','adjust','Adjusted inventory #'.$id,$i->branch_id);
            return $i->fresh();
        },3);
        return $this->ok($i);
    }
    public function movements(Request $r) {
        return $this->ok(InventoryTransaction::whereIn('inventory_id',$this->query($r)->select('id'))->latest()->paginate($this->perPage($r)));
    }
}
