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
        $this->getJson('/api/v1/branches/'.$this->jakarta->id)->assertOk()->assertJsonPath('data.reviews_count',1);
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

    public function test_mobile_profile_and_default_branch_persist(): void
    {
        Sanctum::actingAs($this->customer);
        $this->patchJson('/api/v1/auth/me', ['name'=>'Mobile Customer','email'=>'NEW@EXAMPLE.TEST','default_branch_id'=>$this->jakarta->id])
            ->assertOk()->assertJsonPath('data.email','new@example.test')->assertJsonPath('data.default_branch_id',$this->jakarta->id)->assertJsonStructure(['data'=>['created_at','roles']]);
        $this->getJson('/api/v1/auth/me')->assertJsonPath('data.default_branch_id',$this->jakarta->id);
        $this->bogor->update(['status'=>false]);
        $this->patchJson('/api/v1/auth/me',['default_branch_id'=>$this->bogor->id])->assertUnprocessable();
        $this->patchJson('/api/v1/auth/me',['email'=>$this->admin->email])->assertUnprocessable();
    }

    public function test_read_all_notifications_only_updates_current_customer(): void
    {
        $this->customer->customerNotifications()->create(['title'=>'Own','message'=>'Own message']);
        $other=User::factory()->create();
        $notification=$other->customerNotifications()->create(['title'=>'Other','message'=>'Private']);
        Sanctum::actingAs($this->customer);
        $this->postJson('/api/v1/notifications/read-all')->assertOk();
        $this->getJson('/api/v1/notifications')->assertJsonPath('data.data.0.is_read',true);
        $this->assertFalse($notification->fresh()->is_read);
    }

    public function test_customer_reads_complete_booking_invoice_and_history_contracts(): void
    {
        $id=$this->createBooking();
        $this->getJson('/api/v1/bookings')->assertJsonPath('data.data.0.booking_services.0.service_name','Ganti oli')->assertJsonPath('data.data.0.vehicle.id',$this->vehicle->id);
        Sanctum::actingAs($this->admin);
        foreach (['confirmed','waiting'] as $status) $this->patchJson('/api/v1/admin/bookings/'.$id.'/status',['status'=>$status])->assertOk();
        $this->postJson('/api/v1/admin/bookings/'.$id.'/assign-mechanic',['mechanic_id'=>$this->mechanic->id])->assertOk();
        $this->patchJson('/api/v1/admin/bookings/'.$id.'/status',['status'=>'in_progress'])->assertOk();
        $invoice=$this->postJson('/api/v1/admin/bookings/'.$id.'/finish-service',['before_odometer'=>1000,'after_odometer'=>1002,'diagnosis'=>'Good'])->assertCreated()->json('data.invoice.id');
        $this->postJson('/api/v1/admin/invoices/'.$invoice.'/payments',['payment_method'=>'cash','amount'=>25000,'reference_number'=>'PARTIAL'])->assertCreated()->assertJsonPath('data.status','unpaid');
        Sanctum::actingAs($this->customer);
        $this->getJson('/api/v1/bookings/'.$id)->assertJsonPath('data.status','in_progress')->assertJsonPath('data.invoice.id',$invoice);
        $this->getJson('/api/v1/invoices')->assertJsonPath('data.data.0.booking.branch.name','JKT')->assertJsonPath('data.data.0.items.0.description','Ganti oli');
        $this->getJson('/api/v1/invoices/'.$invoice)->assertJsonPath('data.booking.vehicle.id',$this->vehicle->id)->assertJsonPath('data.payments.0.reference_number','PARTIAL');
        $this->getJson('/api/v1/service-records')->assertOk()->assertJsonPath('data.data.0.mechanic.name','Budi');
        $this->getJson('/api/v1/payments')->assertJsonPath('data.data.0.invoice.invoice_number','INV-'.\App\Models\Booking::find($id)->booking_code);
        $this->getJson('/api/v1/vehicles/'.$this->vehicle->id.'/service-history')->assertJsonPath('data.data.0.service_record.mechanic.name','Budi')->assertJsonPath('data.data.0.invoice.items.0.description','Ganti oli');
        $this->postJson('/api/v1/admin/invoices/'.$invoice.'/payments',['payment_method'=>'cash','amount'=>50000,'reference_number'=>'FORGED'])->assertForbidden();
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/v1/admin/invoices/'.$invoice.'/payments',['payment_method'=>'cash','amount'=>50000,'reference_number'=>'FINAL'])->assertCreated()->assertJsonPath('data.status','paid');
        $this->assertDatabaseHas('bookings',['id'=>$id,'status'=>'completed']);
    }

    public function test_dashboards_enforce_roles_and_branch_scope(): void
    {
        $this->get('/admin')->assertOk()->assertSee('MotoCare');
        $this->get('/super-admin')->assertOk();
        $this->getJson('/api/v1/admin/dashboard')->assertUnauthorized();
        $this->createBooking();
        $from=now()->addDay()->toDateString();
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/admin/dashboard?from='.$from.'&to='.$from)->assertOk()->assertJsonPath('data.total_bookings',1);
        $this->getJson('/api/v1/super-admin/dashboard')->assertForbidden();
        $this->postJson('/api/v1/admin/branches',['name'=>'Forbidden'])->assertNotFound();
        Sanctum::actingAs($this->otherAdmin);
        $this->getJson('/api/v1/admin/dashboard?from='.$from.'&to='.$from.'&branch_id='.$this->jakarta->id)->assertOk()->assertJsonPath('data.total_bookings',0);
        Sanctum::actingAs($this->super);
        $this->getJson('/api/v1/super-admin/dashboard?from='.$from.'&to='.$from)->assertOk()->assertJsonPath('data.total_bookings',1);
        $this->getJson('/api/v1/super-admin/bookings?from='.now()->addDays(2)->toDateString())->assertOk()->assertJsonPath('data.total',0);
    }

    public function test_superadmin_setup_is_visible_in_mobile_catalog(): void
    {
        Sanctum::actingAs($this->super);
        $this->putJson('/api/v1/super-admin/branches/'.$this->bogor->id.'/services/'.$this->service->id,['price'=>90000,'duration_min'=>40,'is_active'=>true])->assertOk();
        $this->postJson('/api/v1/super-admin/admins',['name'=>'New admin','email'=>'admin-new@example.test','phone'=>'081234567899','password'=>'secure-password','password_confirmation'=>'secure-password','managed_branch_id'=>$this->bogor->id])->assertCreated()->assertJsonPath('data.managed_branch.id',$this->bogor->id);
        Sanctum::actingAs($this->customer);
        $this->getJson('/api/v1/branches/'.$this->bogor->id.'/services')->assertOk()->assertJsonPath('data.data.0.price','90000.00')->assertJsonPath('data.data.0.duration_min',40);
    }

    public function test_password_reset_link_and_token_flow(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $this->postJson('/api/v1/auth/forgot-password',['email'=>$this->customer->email])->assertOk();
        \Illuminate\Support\Facades\Notification::assertSentTo($this->customer,\Illuminate\Auth\Notifications\ResetPassword::class);
        $token=\Illuminate\Support\Facades\Password::broker()->createToken($this->customer);
        $this->get('/reset-password?token='.$token.'&email='.urlencode($this->customer->email))->assertOk()->assertSee('Konfirmasi password');
        $this->postJson('/api/v1/auth/reset-password',['email'=>$this->customer->email,'token'=>$token,'password'=>'a-new-password','password_confirmation'=>'a-new-password'])->assertOk();
        $this->postJson('/api/v1/auth/login',['email'=>$this->customer->email,'password'=>'a-new-password'])->assertOk();
    }

    public function test_mobile_browser_cors_preflight(): void
    {
        $this->withHeaders(['Origin'=>'http://localhost:8081','Access-Control-Request-Method'=>'POST','Access-Control-Request-Headers'=>'authorization,content-type'])->options('/api/v1/auth/login')->assertNoContent()->assertHeader('Access-Control-Allow-Origin','*');
    }

    public function test_dashboard_summary_and_recent_bookings_share_branch_and_date_scope(): void
    {
        $id=$this->createBooking();
        $date=now()->addDay()->toDateString();
        Sanctum::actingAs($this->super);
        \Illuminate\Support\Facades\DB::enableQueryLog();
        $this->getJson('/api/v1/super-admin/dashboard?from='.$date.'&to='.$date)
            ->assertOk()->assertJsonPath('data.total_bookings',1)->assertJsonPath('data.status_counts.pending',1)
            ->assertJsonPath('data.bookings_by_branch.0.branch_id',$this->jakarta->id)->assertJsonMissingPath('data.recent_bookings');
        $queries=\Illuminate\Support\Facades\DB::getQueryLog();
        $bookingQueries=array_filter($queries,function($q) {
            preg_match('/\bfrom ["`]?([a-z_]+)/i',$q['query'],$match);
            return ($match[1]??null)==='bookings';
        });
        $this->assertCount(1,$bookingQueries,'Booking aggregates must use one cloud query.');
        $this->getJson('/api/v1/super-admin/dashboard?from='.$date.'&to='.$date.'&include_recent=1')
            ->assertOk()->assertJsonPath('data.recent_bookings.0.id',$id)
            ->assertJsonPath('data.recent_bookings.0.vehicle.plate_number','B1234TST')
            ->assertJsonPath('data.recent_bookings.0.branch.name','JKT');
        Sanctum::actingAs($this->otherAdmin);
        $this->getJson('/api/v1/admin/dashboard?from='.$date.'&to='.$date.'&include_recent=1&branch_id='.$this->jakarta->id)
            ->assertOk()->assertJsonPath('data.total_bookings',0)->assertJsonPath('data.recent_bookings',[]);
    }

    public function test_branch_bootstrap_is_only_available_to_superadmins(): void
    {
        Sanctum::actingAs($this->super);
        $this->getJson('/api/v1/auth/me?include_branches=1')->assertOk()->assertJsonCount(2,'data.branches');
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/auth/me?include_branches=1')->assertOk()->assertJsonMissingPath('data.branches');
        Sanctum::actingAs($this->customer);
        $this->getJson('/api/v1/auth/me?include_branches=1')->assertOk()->assertJsonMissingPath('data.branches');
    }

    public function test_superadmin_can_create_a_branch_from_dashboard_form(): void
    {
        Sanctum::actingAs($this->super);
        $data=['code'=>'DPK','slug'=>'motocare-depok','name'=>'MotoCare Depok','city'=>'Depok','province'=>'Jawa Barat','address'=>'Jl. Margonda 1','phone'=>null,'email'=>null,'opening_time'=>'08:00','closing_time'=>'17:00','latitude'=>null,'longitude'=>null,'status'=>true];
        $response=$this->postJson('/api/v1/super-admin/branches',$data);
        $response->assertCreated()->assertJsonPath('data.name','MotoCare Depok');
        $id=$response->json('data.id');
        $this->assertDatabaseHas('branches',['id'=>$id,'code'=>'DPK','slug'=>'motocare-depok']);
        $this->assertDatabaseHas('activity_logs',['module'=>'branches','action'=>'create','branch_id'=>$id]);
        $this->getJson('/api/v1/super-admin/branches')->assertOk()->assertJsonPath('data.data.0.id',$id);
        Sanctum::actingAs($this->customer);
        $this->getJson('/api/v1/branches/'.$id)->assertOk()->assertJsonPath('data.name','MotoCare Depok');
    }

    public function test_branch_creation_generates_slug_when_dashboard_does_not_send_one(): void
    {
        Sanctum::actingAs($this->super);
        $data=['code'=>'DPK01','name'=>'MotoCare Depok','city'=>'Depok','province'=>'Jawa Barat','address'=>'Jl. Margonda 1','opening_time'=>'08:00','closing_time'=>'17:00','status'=>true];
        $first=$this->postJson('/api/v1/super-admin/branches',$data)->assertCreated();
        $this->assertMatchesRegularExpression('/^motocare-depok-[a-z0-9]{8}$/',$first->json('data.slug'));
        $second=$this->postJson('/api/v1/super-admin/branches',[...$data,'code'=>'DPK02','slug'=>''])->assertCreated();
        $this->assertNotEquals($first->json('data.slug'),$second->json('data.slug'));
        $this->postJson('/api/v1/super-admin/branches',$data)->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->patchJson('/api/v1/super-admin/branches/'.$first->json('data.id'),['name'=>'MotoCare Depok Baru'])->assertOk()->assertJsonPath('data.slug',$first->json('data.slug'));
    }

    public function test_branch_creation_keeps_validation_and_role_protection(): void
    {
        $data=['code'=>'NEW','name'=>'New branch','city'=>'Depok','province'=>'Jawa Barat','address'=>'Alamat contoh','opening_time'=>'17:00','closing_time'=>'08:00'];
        Sanctum::actingAs($this->super);
        $this->postJson('/api/v1/super-admin/branches',$data)->assertUnprocessable();
        $this->assertDatabaseMissing('branches',['code'=>'NEW']);
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/v1/super-admin/branches',[...$data,'opening_time'=>'08:00','closing_time'=>'17:00'])->assertForbidden();
    }

    public function test_sample_branches_are_idempotent_and_preserve_edits_and_archives(): void
    {
        $this->seed(\Database\Seeders\SampleBranchSeeder::class);
        $this->assertEquals(4,Branch::where('code','like','DEMO-%')->count());
        $depok=Branch::where('code','DEMO-DPK')->firstOrFail();
        $depok->update(['name'=>'Nama yang sudah diedit']);
        $bogor=Branch::where('code','DEMO-BGR')->firstOrFail();
        $bogor->delete();
        $this->seed(\Database\Seeders\SampleBranchSeeder::class);
        $this->assertEquals(4,Branch::withTrashed()->where('code','like','DEMO-%')->count());
        $this->assertEquals('Nama yang sudah diedit',$depok->fresh()->name);
        $this->assertSoftDeleted($bogor);
        Sanctum::actingAs($this->customer);
        $this->getJson('/api/v1/branches/'.$depok->id)->assertOk()->assertJsonPath('data.name','Nama yang sudah diedit');
        $this->getJson('/api/v1/branches/'.$bogor->id)->assertNotFound();
    }

    public function test_sample_branch_services_are_visible_in_mobile_and_keep_custom_prices(): void
    {
        $this->seed(\Database\Seeders\SampleBranchServicesSeeder::class);
        $branch=Branch::where('code','DEMO-DPK')->firstOrFail();
        $item=BranchService::where('branch_id',$branch->id)->firstOrFail();
        $item->update(['price'=>99000]);
        $this->seed(\Database\Seeders\SampleBranchServicesSeeder::class);
        $this->assertEquals(99000,$item->fresh()->price);
        $this->assertEquals(3,BranchService::where('branch_id',$branch->id)->count());
        Sanctum::actingAs($this->customer);
        $this->getJson('/api/v1/branches/'.$branch->id.'/services')->assertOk()->assertJsonCount(3,'data.data');
        Sanctum::actingAs($this->super);
        $this->getJson('/api/v1/super-admin/branches/'.$branch->id.'/services')->assertOk()->assertJsonCount(3,'data.data');
    }

    public function test_dashboard_shell_uses_local_sessions_without_database_queries(): void
    {
        config(['session.driver'=>'file']);
        \Illuminate\Support\Facades\DB::flushQueryLog();
        \Illuminate\Support\Facades\DB::enableQueryLog();
        $this->get('/admin')->assertOk()->assertSee('dashboard/http.js')->assertSee('dashboard/views.js')->assertSee('id="sync-status"', false);
        $this->get('/super-admin')->assertOk();
        $this->assertCount(0,\Illuminate\Support\Facades\DB::getQueryLog());
    }
}
