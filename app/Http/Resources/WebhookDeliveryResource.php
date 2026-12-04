<?php

namespace App\Http\Resources;

use App\Models\WebhookDelivery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WebhookDelivery
 */
class WebhookDeliveryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'leadId' => $this->lead_id,
            'event' => $this->event->value,
            // Адрес интеграции пространства знает только админ; участнику показывается её название
            'url' => $this->workspace_webhook_id === null || $request->user()?->isAdmin() ? $this->url : null,
            'integration' => $this->workspaceWebhook?->name,
            'payload' => $this->payload,
            'statusCode' => $this->status_code,
            'responseBody' => $this->response_body,
            'error' => $this->error,
            'attempts' => $this->attempts,
            'isDelivered' => $this->delivered_at !== null,
            'createdAt' => $this->created_at,
            'deliveredAt' => $this->delivered_at,
        ];
    }
}
