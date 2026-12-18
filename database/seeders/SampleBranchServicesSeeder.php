<?php

namespace Database\Seeders;

use App\Models\{Branch, BranchService, Service, ServiceCategory};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SampleBranchServicesSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('SampleBranchServicesSeeder is for development only.');
        }

        $this->call(SampleBranchSeeder::class);
        DB::transaction(function (): void {
            $category=ServiceCategory::withTrashed()->firstOrCreate(['code'=>'DEMO-RUTIN'], ['name'=>'Servis rutin (Contoh)', 'description'=>'Kategori contoh untuk pengembangan.', 'is_active'=>true]);
            if ($category->trashed() || !$category->is_active) return;
            $branches=Branch::whereIn('code',['DEMO-DPK','DEMO-JKS','DEMO-BGR','DEMO-BKS'])->where('status',true)->get();
            foreach ([
                ['OLI', 'Ganti oli (Contoh)', 75000, 30],
                ['TUNEUP', 'Tune up (Contoh)', 150000, 60],
                ['REM', 'Pemeriksaan rem (Contoh)', 50000, 30],
            ] as [$code,$name,$price,$duration]) {
                $service=Service::withTrashed()->firstOrCreate(['code'=>'DEMO-'.$code], [
                    'service_category_id'=>$category->id, 'name'=>$name,
                    'description'=>'Layanan dan harga contoh. Sesuaikan dengan layanan bengkel sebenarnya.',
                    'base_price'=>$price, 'estimated_duration'=>$duration, 'is_active'=>true,
                ]);
                if ($service->trashed() || !$service->is_active) continue;
                foreach ($branches as $branch) {
                    BranchService::firstOrCreate(['branch_id'=>$branch->id,'service_id'=>$service->id], [
                        'price'=>$service->base_price, 'duration_min'=>$service->estimated_duration, 'is_active'=>true,
                    ]);
                }
            }
        });
    }
}
