<?php

namespace App\Http\Resources;

use App\Enums\WorkspaceRole;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            // Роль в пространстве того, кто смотрит: в списке команды это пространство админа
            'role' => ($this->roleIn($viewer?->workspace_id ?? $this->workspace_id) ?? WorkspaceRole::Member)->value,
            // null — пользователь только что зарегистрировался и ещё не назвал пространство
            'workspace' => $this->workspace === null ? null : ['id' => $this->workspace->id, 'name' => $this->workspace->name],
            // Свои пространства видит только сам пользователь
            'workspaces' => $this->when($viewer?->is($this->resource) ?? false, fn (): array => $this->memberships()
                ->with('workspace')
                ->get()
                ->sortBy(fn (Membership $membership): string => $membership->workspace->created_at.$membership->workspace->id)
                ->map(fn (Membership $membership): array => [
                    'id' => $membership->workspace->id,
                    'name' => $membership->workspace->name,
                    'role' => $membership->role->value,
                ])
                ->values()
                ->all()),
            'formsCount' => $this->whenCounted('forms'),
            'createdAt' => $this->created_at,
        ];
    }
}
