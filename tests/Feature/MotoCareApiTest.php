<?php

namespace Tests\Feature;

use App\Models\{BookingSlot,Branch,BranchService,Mechanic,Service,ServiceCategory,User,Vehicle};
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MotoCareApiTest extends TestCase
{
    use RefreshDatabase;

    private Branch $jakarta;
    private Branch $bogor;
    private User $customer;
    private User $admin;
    private User $otherAdmin;
    private User $super;
    private Vehicle $vehicle;
    private BookingSlot $slot;
    private Service $service;
    private Mechanic $mechanic;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->jakarta=$this->branch('JKT');
        $this->bogor=$this->branch('BGR');
        $this->customer=User::factory()->create(); $this->customer->assignRole('customer');
        $this->admin=User::factory()->create(); $this->admin->forceFill(['managed_branch_id'=>$this->jakarta->id])->save(); $this->admin->assignRole('branch-admin');
        $this->otherAdmin=User::factory()->create(); $this->otherAdmin->forceFill(['managed_branch_id'=>$this->bogor->id])->save(); $this->otherAdmin->assignRole('branch-admin');
        $this->super=User::factory()->create(); $this->super->assignRole('super-admin');
        $this->vehicle=$this->customer->vehicles()->create(['plate_number'=>'B1234TST','series'=>'Beat','model'=>'Deluxe','year'=>2024,'engine_number'=>'EN123','frame_number'=>'FR123','odometer'=>1000]);
        $category=ServiceCategory::create(['code'=>'CAT1','name'=>'Oli']);
        $this->service=Service::create(['service_category_id'=>$category->id,'code'=>'SRV1','name'=>'Ganti oli','base_price'=>75000,'estimated_duration'=>30]);
        BranchService::create(['branch_id'=>$this->jakarta->id,'service_id'=>$this->service->id,'price'=>75000,'duration_min'=>30]);
        $this->slot=BookingSlot::create(['branch_id'=>$this->jakarta->id,'slot_date'=>now()->addDay()->toDateString(),'start_time'=>'09:00','end_time'=>'10:00','max_capacity'=>1]);
        $this->mechanic=Mechanic::create(['branch_id'=>$this->jakarta->id,'employee_code'=>'MEC1','name'=>'Budi']);
    }

    private function branch(string $code): Branch
    {
        return Branch::create(['code'=>$code,'slug'=>strtolower($code),'name'=>$code,'address'=>'Test','city'=>$code,'province'=>'Test','opening_time'=>'08:00','closing_time'=>'17:00','status'=>true]);
    }

    private function createBooking(): int
    {
        Sanctum::actingAs($this->customer);
        return $this->postJson('/api/v1/bookings',['vehicle_id'=>$this->vehicle->id,'branch_id'=>$this->jakarta->id,'booking_slot_id'=>$this->slot->id,'services'=>[['service_id'=>$this->service->id]]])->assertCreated()->json('data.id');
    }

    public function test_auth_registration_cannot_escalate_role(): void
    {
        $resp=$this->postJson('/api/v1/auth/register',['name'=>'New customer','email'=>'new@example.test','phone'=>'0899999999','password'=>'LongPass123!','password_confirmation'=>'LongPass123!','role'=>'super-admin','managed_branch_id'=>$this->jakarta->id]);
        $resp->assertCreated()->assertJsonPath('data.user.roles.0','customer')->assertJsonPath('data.user.managed_branch_id',null);
        $this->withToken($resp->json('data.token'))->getJson('/api/v1/super-admin/dashboard')->assertForbidden();
    }

    public function test_booking_scope_and_capacity(): void
    {
        $id=$this->createBooking();
        $this->assertEquals(1,$this->slot->fresh()->current_capacity);
        Sanctum::actingAs($this->otherAdmin);
        $this->getJson('/api/v1/admin/bookings/'.$id)->assertNotFound();
        $this->patchJson('/api/v1/admin/bookings/'.$id.'/status',['status'=>'confirmed'])->assertNotFound();
        $this->getJson('/api/v1/admin/customers')->assertJsonPath('data.total',0);
        Sanctum::actingAs($this->super);
        $this->getJson('/api/v1/super-admin/bookings/'.$id)->assertOk();
        $other=User::factory()->create(); $other->assignRole('customer');
        $v=$other->vehicles()->create(['plate_number'=>'B5678TST','series'=>'Beat','model'=>'Deluxe','year'=>2024,'engine_number'=>'EN456','frame_number'=>'FR456']);
        Sanctum::actingAs($other);
        $this->getJson('/api/v1/bookings/'.$id)->assertNotFound();
        $this->postJson('/api/v1/bookings',['vehicle_id'=>$v->id,'branch_id'=>$this->jakarta->id,'booking_slot_id'=>$this->slot->id,'services'=>[['service_id'=>$this->service->id]]])->assertConflict();
        Sanctum::actingAs($this->customer);
        $this->postJson('/api/v1/bookings/'.$id.'/cancel')->assertOk();
        $this->assertEquals(0,$this->slot->fresh()->current_capacity);
    }

    public function test_full_service_lifecycle(): void
    {
        $id=$this->createBooking();
        Sanctum::actingAs($this->admin);
        $this->patchJson('/api/v1/admin/bookings/'.$id.'/status',['status'=>'in_progress'])->assertConflict();
        $this->patchJson('/api/v1/admin/bookings/'.$id.'/status',['status'=>'confirmed'])->assertOk();
        $this->postJson('/api/v1/admin/bookings/'.$id.'/assign-mechanic',['mechanic_id'=>$this->mechanic->id])->assertOk();
        $this->patchJson('/api/v1/admin/bookings/'.$id.'/status',['status'=>'waiting'])->assertOk();
        $this->patchJson('/api/v1/admin/bookings/'.$id.'/status',['status'=>'in_progress'])->assertOk();
        $invoice=$this->postJson('/api/v1/admin/bookings/'.$id.'/finish-service',['before_odometer'=>1000,'after_odometer'=>1001,'diagnosis'=>'Normal'])->assertCreated()->json('data.invoice.id');
        $this->postJson('/api/v1/admin/invoices/'.$invoice.'/payments',['payment_method'=>'cash','amount'=>75001,'reference_number'=>'TEST-OVER'])->assertUnprocessable();
        $this->postJson('/api/v1/admin/invoices/'.$invoice.'/payments',['payment_method'=>'cash','amount'=>75000,'reference_number'=>'TEST-PAID'])->assertCreated()->assertJsonPath('data.status','paid');
        $this->assertDatabaseHas('bookings',['id'=>$id,'status'=>'completed']);
        Sanctum::actingAs($this->customer);
        $this->getJson('/api/v1/vehicles/'.$this->vehicle->id.'/service-history')->assertOk()->assertJsonPath('data.total',1);
        $this->postJson('/api/v1/bookings/'.$id.'/review',['rating'=>5])->assertCreated();
        $this->postJson('/api/v1/bookings/'.$id.'/review',['rating'=>5])->assertConflict();
    }

    public function test_branch_mismatch_and_invalid_mechanic(): void
    {
        Sanctum::actingAs($this->customer);
        $this->postJson('/api/v1/bookings',['vehicle_id'=>$this->vehicle->id,'branch_id'=>$this->bogor->id,'booking_slot_id'=>$this->slot->id,'services'=>[['service_id'=>$this->service->id]]])->assertNotFound();
        $id=$this->createBooking();
        Sanctum::actingAs($this->admin);
        $this->patchJson('/api/v1/admin/bookings/'.$id.'/status',['status'=>'confirmed'])->assertOk();
        $wrong=Mechanic::create(['branch_id'=>$this->bogor->id,'employee_code'=>'MEC2','name'=>'Andi']);
        $this->postJson('/api/v1/admin/bookings/'.$id.'/assign-mechanic',['mechanic_id'=>$wrong->id])->assertNotFound();
    }

    public function test_login_issues_token_and_logout_revokes_it(): void
    {
        $token=$this->postJson('/api/v1/auth/login',['email'=>$this->customer->email,'password'=>'password'])->assertOk()->json('data.token');
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();
        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertDatabaseCount('personal_access_tokens',0);
    }

    public function test_inventory_adjustment_is_scoped_and_cannot_go_negative(): void
    {
        Sanctum::actingAs($this->super);
        $part=$this->postJson('/api/v1/super-admin/spareparts',['code'=>'P1','name'=>'Oil filter'])->assertCreated()->json('data.id');
        $inventory=$this->putJson('/api/v1/super-admin/branches/'.$this->jakarta->id.'/inventory/'.$part,['min_stock'=>1,'selling_price'=>30000])->assertOk()->json('data.id');
        Sanctum::actingAs($this->otherAdmin);
        $this->postJson('/api/v1/admin/inventories/'.$inventory.'/adjust',['quantity_delta'=>5,'reason'=>'Receipts'])->assertNotFound();
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/v1/admin/inventories/'.$inventory.'/adjust',['quantity_delta'=>5,'reason'=>'Receipts'])->assertOk()->assertJsonPath('data.stock',5);
        $this->postJson('/api/v1/admin/inventories/'.$inventory.'/adjust',['quantity_delta'=>-6,'reason'=>'Adjustment'])->assertConflict();
    }
}
