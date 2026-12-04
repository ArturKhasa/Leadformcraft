<?php

namespace App\Http\Controllers;

use App\Enums\WebhookEvent;
use App\Http\Resources\WebhookDeliveryResource;
use App\Jobs\DeliverWebhook;
use App\Models\Form;
use App\Models\WebhookDelivery;
use App\Models\WorkspaceWebhook;
use App\Rules\PublicUrl;
use App\Support\WebhookPayload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FormWebhookController extends Controller
{
    public function show(Form $form): JsonResponse
    {
        return $this->settings($form);
    }

    public function update(Request $request, Form $form): JsonResponse
    {
        $data = $request->validate([
            'url' => ['present', 'nullable', 'string', 'max:2048', new PublicUrl],
            'onCompleted' => ['required', 'boolean'],
            'onMissed' => ['required', 'boolean'],
            'regenerateSecret' => ['sometimes', 'boolean'],
            // Интеграция пространства вместо собственного адреса; null — отправлять на свой адрес
            'integrationId' => ['sometimes', 'nullable', 'uuid', Rule::exists('workspace_webhooks', 'id')->where('workspace_id', $form->workspace_id)],
        ]);

        $form->fill([
            ...(array_key_exists('integrationId', $data) ? ['workspace_webhook_id' => $data['integrationId']] : []),
            'webhook_url' => $data['url'],
            'webhook_on_completed' => $data['onCompleted'],
            'webhook_on_missed' => $data['onMissed'],
        ]);

        if ($data['regenerateSecret'] ?? false) {
            $form->webhook_secret = Str::random(40);
        }

        $form->save();

        return $this->settings($form);
    }

    public function test(Form $form): WebhookDeliveryResource
    {
        $target = $form->webhookTarget();

        if ($target === null) {
            throw ValidationException::withMessages(['url' => 'Сначала сохраните адрес webhook или выберите интеграцию.']);
        }

        $delivery = $form->deliveries()->create([
            'event' => WebhookEvent::Test,
            'workspace_webhook_id' => $target['workspace_webhook_id'],
            'url' => $target['url'],
            'payload' => WebhookPayload::sample($form->load('blocks')),
        ]);

        DeliverWebhook::dispatchSync($delivery);

        return new WebhookDeliveryResource($delivery->refresh());
    }

    public function deliveries(Form $form): AnonymousResourceCollection
    {
        return WebhookDeliveryResource::collection(
            $form->deliveries()->latest()->orderBy('id')->paginate(20),
        );
    }

    public function retry(Form $form, WebhookDelivery $delivery): JsonResponse
    {
        // Повтор идёт на текущий адрес формы: его могли поправить после неудачной отправки.
        if (($target = $form->webhookTarget()) !== null) {
            $delivery->update(['url' => $target['url'], 'workspace_webhook_id' => $target['workspace_webhook_id']]);
        }

        DeliverWebhook::dispatch($delivery);

        return response()->json(status: 202);
    }

    private function settings(Form $form): JsonResponse
    {
        return response()->json([
            'url' => $form->webhook_url,
            'secret' => $form->webhook_secret,
            'onCompleted' => $form->webhook_on_completed,
            'onMissed' => $form->webhook_on_missed,
            'integrationId' => $form->workspace_webhook_id,
            // Интеграции пространства на выбор. Адрес и секрет знает только админ — здесь одни названия.
            'integrations' => $form->workspace?->webhooks()->orderBy('name')->orderBy('id')->get(['id', 'name'])
                ->map(fn (WorkspaceWebhook $webhook): array => ['id' => $webhook->id, 'name' => $webhook->name])
                ->all() ?? [],
        ]);
    }
}
