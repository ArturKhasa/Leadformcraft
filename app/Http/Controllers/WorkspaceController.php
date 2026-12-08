<?php

namespace App\Http\Controllers;

use App\Enums\WorkspaceRole;
use App\Http\Resources\UserResource;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkspaceController extends Controller
{
    /**
     * Пользователь называет новое пространство, становится его владельцем и админом и сразу переходит в него.
     * Первое создаётся после регистрации, следующие — из меню пространств.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);

        if (Workspace::where('owner_id', $user->id)->count() >= Workspace::MAX_OWNED) {
            throw ValidationException::withMessages(['name' => 'Можно создать не больше '.Workspace::MAX_OWNED.' пространств.']);
        }

        DB::transaction(function () use ($user, $data): void {
            $workspace = new Workspace(['name' => trim($data['name'])]);
            $workspace->forceFill(['owner_id' => $user->id])->save();
            $workspace->addMember($user, WorkspaceRole::Admin);
            $user->forceFill(['workspace_id' => $workspace->id])->save();
        });

        return (new UserResource($user->unsetRelations()->load('workspace')))->response()->setStatusCode(201);
    }

    /**
     * Переход в другое своё пространство: дальше все разделы показывают его данные.
     */
    public function switch(Request $request, Workspace $workspace): UserResource
    {
        $user = $request->user();

        abort_if($user->roleIn($workspace->id) === null, 404);

        $user->forceFill(['workspace_id' => $workspace->id])->save();

        return new UserResource($user->unsetRelations()->load('workspace'));
    }

    public function update(Request $request): UserResource
    {
        $user = $request->user();
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);

        $user->workspace->update(['name' => trim($data['name'])]);

        return new UserResource($user);
    }
}
