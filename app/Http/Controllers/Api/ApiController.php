<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

abstract class ApiController extends Controller
{
    protected function ok($data = null, string $message = 'Success', int $status = 200)
    {
        return response()->json(['success'=>true,'message'=>$message,'data'=>$data], $status);
    }

    protected function scopeBranch(Builder $query, User $actor, string $column = 'branch_id'): Builder
    {
        if ($actor->hasRole('super-admin')) return $query;
        abort_unless($actor->hasRole('branch-admin') && $actor->managed_branch_id, 403);
        return $query->where($column, $actor->managed_branch_id);
    }

    protected function assertBranch(User $actor, int $branchId): void
    {
        abort_unless($actor->hasRole('super-admin') || ($actor->hasRole('branch-admin') && (int) $actor->managed_branch_id === $branchId), 403);
    }

    protected function perPage(Request $r): int
    {
        return min(100, max(1, (int) $r->input('per_page', 20)));
    }

    protected function audit(Request $r, string $module, string $action, string $description, ?int $branchId = null): void
    {
        ActivityLog::create(['user_id'=>$r->user()->id,'branch_id'=>$branchId,'module'=>$module,'action'=>$action,'description'=>$description,'ip_address'=>$r->ip(),'user_agent'=>substr($r->userAgent() ?? '', 0, 1000)]);
    }
}
