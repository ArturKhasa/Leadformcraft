<?php

namespace App\Support;

use App\Enums\WebhookEvent;
use App\Jobs\DeliverWebhook;
use App\Models\Lead;
use App\Models\WebhookDelivery;

/**
 * Ставит событие заявки в очередь на отправку, если форма подписана на него и у неё есть адрес:
 * собственный или выбранная интеграция пространства.
 */
final class WebhookDispatcher
{
    public function dispatch(Lead $lead, WebhookEvent $event): ?WebhookDelivery
    {
        $form = $lead->form;

        $isSubscribed = match ($event) {
            WebhookEvent::LeadCompleted => $form->webhook_on_completed,
            WebhookEvent::LeadMissed => $form->webhook_on_missed,
            WebhookEvent::Test => true,
        };

        $target = $form->webhookTarget();

        if ($target === null || ! $isSubscribed) {
            return null;
        }

        $delivery = $form->deliveries()->create([
            'lead_id' => $lead->id,
            'workspace_webhook_id' => $target['workspace_webhook_id'],
            'event' => $event,
            'url' => $target['url'],
            'payload' => WebhookPayload::forLead($event, $lead),
        ]);

        DeliverWebhook::dispatch($delivery);

        return $delivery;
    }
}
