<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RequireRole
{
    public function handle(Request $request, Closure $next, string ...$roles)
    {
        $user = $request->user();
        abort_unless($user && $user->status && $user->hasAnyRole($roles), 403, 'Access denied.');
        if ($user->hasRole('branch-admin')) {
            abort_unless($user->managed_branch_id && $user->managedBranch()->where('status', true)->exists(), 403, 'Branch is inactive or not assigned.');
        }
        return $next($request);
    }
}
