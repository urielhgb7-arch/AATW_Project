<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The statistics role restriction must not be bypassed by generic Gate permissions. */
final class RequireStatsRole
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->hasRole(['admin', 'accountant'], 'web'), 403, 'Role insuffisant.');

        return $next($request);
    }
}
