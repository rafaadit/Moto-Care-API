<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('spareparts', function (Blueprint $table) {
            $table->id();
            $table->string('code',50)->unique();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('inventories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('sparepart_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('stock')->default(0);
            $table->unsignedInteger('min_stock')->default(0);
            $table->decimal('selling_price',12,2);
            $table->timestamps();
            $table->unique(['branch_id','sparepart_id']);
        });
        Schema::create('inventory_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventory_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained()->restrictOnDelete();
            $table->integer('quantity_delta');
            $table->string('reason');
            $table->timestamps();
        });
        Schema::create('service_record_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_record_id')->constrained()->restrictOnDelete();
            $table->foreignId('inventory_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->unsignedInteger('qty');
            $table->decimal('unit_price',12,2);
            $table->decimal('subtotal',12,2);
            $table->timestamps();
        });
        if (DB::getDriverName()==='pgsql') {
            $roles=DB::table('pg_roles')->whereIn('rolname',['anon','authenticated'])->pluck('rolname')->all();
            if ($roles) foreach(['spareparts','inventories','inventory_transactions','service_record_parts'] as $table) {
                DB::statement('ALTER TABLE public."'.$table.'" ENABLE ROW LEVEL SECURITY');
                foreach($roles as $role) DB::statement('REVOKE ALL ON TABLE public."'.$table.'" FROM "'.$role.'"');
            }
        }
    }
    public function down(): void
    {
        foreach(['service_record_parts','inventory_transactions','inventories','spareparts'] as $table) Schema::dropIfExists($table);
    }
};
