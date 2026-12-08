<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Пока пользователь не назвал своё пространство, рабочие разделы ему недоступны.
 * Все рабочие запросы относятся к пространству, выбранному сейчас (users.workspace_id).
 */
class EnsureUserHasWorkspace
{
    public function handle(Request $request, Closure $next): Response
    {
        $workspaceId = $request->user()?->workspace_id;

        if ($workspaceId === null) {
            return response()->json(['code' => 'workspace_required', 'message' => 'Сначала создайте пространство.'], 409);
        }

        // Страница, открытая до переключения пространства в другой вкладке, не должна писать в новое.
        if ($request->hasHeader('X-Workspace') && $request->header('X-Workspace') !== $workspaceId) {
            return response()->json(['code' => 'workspace_changed', 'message' => 'Вы переключились на другое пространство. Обновите страницу.'], 409);
        }

        return $next($request);
    }
}
