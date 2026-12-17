<?php

namespace Database\Seeders;

use App\Models\{Branch, BranchService, BookingSlot, Mechanic, Service, ServiceCategory};
use Illuminate\Database\Seeder;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment(['local','testing'])) throw new \RuntimeException('DemoSeeder is for development only.');
        $category=ServiceCategory::firstOrCreate(['code'=>'CAT-DEMO'],['name'=>'Service berkala']);
        $service=Service::firstOrCreate(['code'=>'SRV-DEMO'],['service_category_id'=>$category->id,'name'=>'Ganti oli','estimated_duration'=>30,'base_price'=>75000]);
        foreach (['JKT'=>'Jakarta','BGR'=>'Bogor'] as $code=>$city) {
            $branch=Branch::firstOrCreate(['code'=>'BR-'.$code],['name'=>'MotoCare '.$city,'slug'=>strtolower($city),'address'=>'Alamat demo','city'=>$city,'province'=>$city==='Jakarta'?'DKI Jakarta':'Jawa Barat','opening_time'=>'08:00','closing_time'=>'17:00']);
            Mechanic::firstOrCreate(['employee_code'=>'MEC-'.$code],['branch_id'=>$branch->id,'name'=>'Mekanik '.$city,'specialization'=>'Service berkala']);
            BranchService::firstOrCreate(['branch_id'=>$branch->id,'service_id'=>$service->id],['price'=>75000,'duration_min'=>30]);
            for($i=1;$i<=7;$i++) foreach(['08:00','09:00','10:00','11:00','13:00','14:00','15:00'] as $time) {
                BookingSlot::firstOrCreate(['branch_id'=>$branch->id,'slot_date'=>now()->addDays($i)->toDateString(),'start_time'=>$time],['end_time'=>sprintf('%02d:00',((int)substr($time,0,2))+1),'max_capacity'=>1]);
            }
        }
    }
}
