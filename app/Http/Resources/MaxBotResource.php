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
            'platform' => $this->platform->value,
            'name' => $this->name,
            'username' => $this->username,
            // Общий бот сервиса доступен всем пространствам, настраивает его только пространство-владелец
            'shared' => $this->is_shared,
            'canManage' => $canManage = $request->user()?->can('update', $this->resource) ?? false,
            'defaultFormId' => $this->when($canManage, $this->default_form_id),
            'link' => $this->link(),
            // Адрес для настроек мини-приложения бота в MAX или в BotFather
            'miniAppUrl' => $this->when($canManage, $this->miniAppUrl()),
            'createdAt' => $this->created_at,
        ];
    }
}
