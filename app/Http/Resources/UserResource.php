<?php

namespace App\Http\Resources;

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
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role->value,
            // null — пользователь только что зарегистрировался и ещё не назвал пространство
            'workspace' => $this->workspace === null ? null : ['id' => $this->workspace->id, 'name' => $this->workspace->name],
            'formsCount' => $this->whenCounted('forms'),
            'createdAt' => $this->created_at,
        ];
    }
}
