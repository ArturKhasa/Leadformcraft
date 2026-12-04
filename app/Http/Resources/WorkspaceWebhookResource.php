<?php

namespace App\Http\Resources;

use App\Models\WorkspaceWebhook;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Полные сведения об интеграции — только для админов пространства.
 *
 * @mixin WorkspaceWebhook
 */
class WorkspaceWebhookResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'url' => $this->url,
            'secret' => $this->secret,
            'formsCount' => $this->whenCounted('forms'),
            'createdAt' => $this->created_at,
        ];
    }
}
