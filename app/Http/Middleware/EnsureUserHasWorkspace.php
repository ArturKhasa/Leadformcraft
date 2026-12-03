<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Пока пользователь не назвал своё пространство, рабочие разделы ему недоступны.
 */
class EnsureUserHasWorkspace
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->workspace_id === null) {
            return response()->json(['code' => 'workspace_required', 'message' => 'Сначала создайте пространство.'], 409);
        }

        return $next($request);
    }
}
