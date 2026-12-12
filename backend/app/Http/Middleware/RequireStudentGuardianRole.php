<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireStudentGuardianRole
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('DELETE')) {
            $roles = ['admin'];
        } elseif ($request->isMethod('GET') && $request->is('api/v1/students*')) {
            $roles = ['admin', 'accountant', 'secretary', 'guardian'];
        } else {
            $roles = ['admin', 'secretary'];
        }
        abort_unless($request->user()?->hasRole($roles, 'web'), 403, 'Rôle insuffisant.');

        return $next($request);
    }
}
