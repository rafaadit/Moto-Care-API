<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        foreach (['branches','mechanics','service_categories','services'] as $name) {
            Schema::table($name, fn(Blueprint $table) => $table->softDeletes());
        }
        Schema::table('service_categories', function (Blueprint $table) {
            $table->string('code', 40)->nullable()->unique();
        });
        DB::table('service_categories')->orderBy('id')->eachById(function ($row) {
            DB::table('service_categories')->where('id', $row->id)->update(['code' => 'CAT-'.$row->id]);
        });
        Schema::table('booking_services', function (Blueprint $table) {
            $table->string('service_name')->nullable();
            $table->decimal('discount', 12, 2)->default(0);
            $table->text('technician_notes')->nullable();
        });
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->foreignId('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->index(['branch_id', 'created_at']);
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->index(['branch_id', 'status']);
            $table->index(['vehicle_id', 'status']);
            $table->index(['booking_slot_id', 'status']);
        });
        Schema::create('branch_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_id')->constrained()->restrictOnDelete();
            $table->decimal('price', 12, 2);
            $table->unsignedInteger('duration_min');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['branch_id','service_id']);
        });
        // Preserve existing global catalog by assigning it to existing active branches.
        DB::table('branches')->orderBy('id')->eachById(function ($branch) {
            DB::table('services')->orderBy('id')->eachById(function ($service) use ($branch) {
                DB::table('branch_services')->insert(['branch_id'=>$branch->id,'service_id'=>$service->id,'price'=>$service->base_price,'duration_min'=>$service->estimated_duration,'is_active'=>$service->is_active,'created_at'=>now(),'updated_at'=>now()]);
            });
        });
        Schema::create('service_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('mechanic_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('before_odometer');
            $table->unsignedInteger('after_odometer');
            $table->text('diagnosis');
            $table->text('work_notes')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained()->restrictOnDelete();
            $table->string('invoice_number')->unique();
            $table->decimal('subtotal', 12, 2);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('tax', 12, 2)->default(0);
            $table->decimal('grand_total', 12, 2);
            $table->string('status')->default('unpaid');
            $table->timestamp('issued_at');
            $table->timestamps();
        });
        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->string('description');
            $table->unsignedInteger('qty');
            $table->decimal('unit_price', 12, 2);
            $table->decimal('subtotal', 12, 2);
            $table->timestamps();
        });
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->string('payment_method');
            $table->decimal('amount', 12, 2);
            $table->string('status')->default('success');
            $table->string('reference_number')->nullable()->unique();
            $table->timestamp('paid_at');
            $table->timestamps();
        });
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->text('comment')->nullable();
            $table->timestamps();
        });
        Schema::create('customer_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('title');
            $table->text('message');
            $table->boolean('is_read')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['user_id','is_read']);
        });
    }

    public function down(): void
    {
        foreach (['customer_notifications','reviews','payments','invoice_items','invoices','service_records','branch_services'] as $name) Schema::dropIfExists($name);
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['branch_id','status']);
            $table->dropIndex(['vehicle_id','status']);
            $table->dropIndex(['booking_slot_id','status']);
        });
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->dropIndex(['branch_id','created_at']);
            $table->dropConstrainedForeignId('branch_id');
        });
        Schema::table('booking_services', fn(Blueprint $table) => $table->dropColumn(['service_name','discount','technician_notes']));
        Schema::table('service_categories', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->dropColumn('code');
        });
        foreach (['branches','mechanics','service_categories','services'] as $name) Schema::table($name, fn(Blueprint $table) => $table->dropSoftDeletes());
    }
};
