<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
class DocsAccess
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(app()->environment(['local','testing']) || config('motocare.public_docs'),404);
        return $next($request);
    }
}
