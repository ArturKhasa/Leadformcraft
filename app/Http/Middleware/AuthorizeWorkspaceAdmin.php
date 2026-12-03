<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Пропускает только админа собственного пространства (политика WorkspacePolicy::manageUsers).
 */
class AuthorizeWorkspaceAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        Gate::authorize('manageUsers', $request->user()->workspace);

        return $next($request);
    }
}
