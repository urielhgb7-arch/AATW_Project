<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireReferenceRole
{
    public function handle(Request $request, Closure $next): Response
    {
        $roles = ($request->isMethod('GET') || $request->isMethod('HEAD'))
            ? ['admin', 'accountant', 'secretary']
            : ['admin'];

        // This independent role check also prevents a generic Spatie permission such as
        // "delete" or "viewAny" from bypassing a policy through Gate::before.
        abort_unless($request->user()?->hasRole($roles, 'web'), 403, 'Role insuffisant.');

        return $next($request);
    }
}
