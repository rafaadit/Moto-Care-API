<?php

namespace Database\Seeders;

use App\Models\Branch;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SampleBranchSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('SampleBranchSeeder is for development only.');
        }

        DB::transaction(function (): void {
            foreach ([
                ['DPK', 'Depok', 'Jawa Barat'],
                ['JKS', 'Jakarta Selatan', 'DKI Jakarta'],
                ['BGR', 'Bogor', 'Jawa Barat'],
                ['BKS', 'Bekasi', 'Jawa Barat'],
            ] as [$code, $city, $province]) {
                // Do not overwrite edits or restore branches that were deliberately archived.
                Branch::withTrashed()->firstOrCreate(['code' => 'DEMO-'.$code], [
                    'name' => 'MotoCare '.$city.' (Contoh)',
                    'slug' => 'motocare-contoh-'.strtolower($code),
                    'address' => 'Alamat contoh cabang '.$city.'. Ganti dengan alamat bengkel sebenarnya.',
                    'city' => $city,
                    'province' => $province,
                    'opening_time' => '08:00',
                    'closing_time' => '17:00',
                    'status' => true,
                ]);
            }
        });
    }
}
