<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        if (! $request->user() || ! $request->user()->hasAnyRole($roles)) {
            abort(403, 'You are not authorized to perform this action.');
        }

        if (
            in_array('citizen', $roles, true)
            && $request->user()->role === 'citizen'
            && $request->user()->email_verified_at === null
        ) {
            abort(403, 'Verify your email address before participating.');
        }

        return $next($request);
    }
}
