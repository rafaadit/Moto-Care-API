<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') return;
        $roles=DB::table('pg_roles')->whereIn('rolname',['anon','authenticated'])->pluck('rolname')->all();
        if (!$roles) return;
        $tables=['branches','users','password_reset_tokens','sessions','cache','cache_locks','jobs','job_batches','failed_jobs','migrations','permissions','roles','model_has_roles','model_has_permissions','role_has_permissions','vehicles','mechanics','service_categories','services','booking_slots','bookings','booking_services','booking_histories','activity_logs','branch_services','service_records','invoices','invoice_items','payments','reviews','customer_notifications','personal_access_tokens'];
        foreach ($tables as $table) {
            DB::statement('ALTER TABLE public."'.$table.'" ENABLE ROW LEVEL SECURITY');
            foreach ($roles as $role) DB::statement('REVOKE ALL ON TABLE public."'.$table.'" FROM "'.$role.'"');
        }
    }
    public function down(): void
    {
        // Intentionally do not reopen data to the Supabase Data API on rollback.
    }
};
