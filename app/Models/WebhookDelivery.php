<?php

namespace App\Models;

use App\Enums\WebhookEvent;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['lead_id', 'workspace_webhook_id', 'event', 'url', 'payload', 'status_code', 'response_body', 'error', 'attempts', 'delivered_at'])]
class WebhookDelivery extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event' => WebhookEvent::class,
            'payload' => 'array',
            'delivered_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Form, $this>
     */
    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    /**
     * @return BelongsTo<WorkspaceWebhook, $this>
     */
    public function workspaceWebhook(): BelongsTo
    {
        return $this->belongsTo(WorkspaceWebhook::class);
    }

    /**
     * Секрет подписи: интеграции пространства, если отправка шла через неё, иначе самой формы.
     */
    public function signingSecret(): string
    {
        return $this->workspaceWebhook?->secret ?? $this->form->webhook_secret;
    }

    /**
     * @return BelongsTo<Lead, $this>
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }
}
