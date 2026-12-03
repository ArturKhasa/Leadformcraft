<?php

namespace App\Http\Controllers;

use App\Enums\WorkspaceRole;
use App\Http\Resources\UserResource;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WorkspaceController extends Controller
{
    /**
     * Первый шаг после регистрации: пользователь называет пространство и становится его админом.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_if($user->workspace_id !== null, 409, 'Вы уже состоите в пространстве.');

        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);

        DB::transaction(function () use ($user, $data): void {
            $workspace = Workspace::create(['name' => trim($data['name'])]);
            $user->forceFill(['workspace_id' => $workspace->id, 'role' => WorkspaceRole::Admin])->save();
        });

        return (new UserResource($user->load('workspace')))->response()->setStatusCode(201);
    }

    public function update(Request $request): UserResource
    {
        $user = $request->user();
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);

        $user->workspace->update(['name' => trim($data['name'])]);

        return new UserResource($user);
    }
}
