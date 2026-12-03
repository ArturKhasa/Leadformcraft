<?php

namespace App\Support;

use App\Enums\WebhookEvent;
use App\Jobs\DeliverWebhook;
use App\Models\Lead;
use App\Models\WebhookDelivery;

/**
 * Ставит событие заявки в очередь на отправку, если webhook формы на него подписан.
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

        if (blank($form->webhook_url) || ! $isSubscribed) {
            return null;
        }

        $delivery = $form->deliveries()->create([
            'lead_id' => $lead->id,
            'event' => $event,
            'url' => $form->webhook_url,
            'payload' => WebhookPayload::forLead($event, $lead),
        ]);

        DeliverWebhook::dispatch($delivery);

        return $delivery;
    }
}
