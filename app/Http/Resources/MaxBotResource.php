<?php

namespace App\Http\Resources;

use App\Models\MaxBot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MaxBot
 */
class MaxBotResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'defaultFormId' => $this->default_form_id,
            // Адрес для поля «Мини-приложение» в настройках бота на платформе MAX
            'miniAppUrl' => url("/max/{$this->username}"),
            'createdAt' => $this->created_at,
        ];
    }
}
