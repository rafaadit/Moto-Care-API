<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $definitions=[
            'customer'=>['vehicles.own','bookings.own','history.own','reviews.own'],
            'branch-admin'=>['branches.own','mechanics.manage','slots.manage','bookings.manage','services.configure','finance.manage','reports.branch'],
            'super-admin'=>['branches.manage','admins.manage','customers.global','mechanics.manage','slots.manage','bookings.manage','services.manage','services.configure','finance.manage','reports.global','audit.global'],
        ];
        foreach($definitions as $role=>$permissions) {
            $r=Role::findOrCreate($role,'web');
            $r->syncPermissions(array_map(fn($p)=>Permission::findOrCreate($p,'web'),$permissions));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
