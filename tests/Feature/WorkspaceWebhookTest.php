<?php

namespace Tests\Feature;

use App\Enums\WebhookEvent;
use App\Jobs\DeliverWebhook;
use App\Models\Form;
use App\Models\Lead;
use App\Models\User;
use App\Models\WorkspaceWebhook;
use App\Rules\PublicUrl;
use App\Support\WebhookDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WorkspaceWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        PublicUrl::resolveHostsUsing(fn (string $host): array => match ($host) {
            'crm.example.com', 'new.example.com' => ['93.184.216.34'],
            'internal.example.com' => ['10.0.0.5'],
            default => [],
        });
    }

    protected function tearDown(): void
    {
        PublicUrl::resolveHostsUsing(null);

        parent::tearDown();
    }

    /**
     * Админ, участник его пространства, интеграция пространства и форма участника.
     *
     * @return array{0: User, 1: User, 2: WorkspaceWebhook, 3: Form}
     */
    private function workspace(): array
    {
        $admin = User::factory()->create();
        $member = User::factory()->member($admin->workspace)->create();
        $webhook = WorkspaceWebhook::factory()->for($admin->workspace)->create(['name' => 'Битрикс24']);

        return [$admin, $member, $webhook, Form::factory()->for($member)->create()];
    }

    public function test_admin_manages_workspace_integrations(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin);

        $created = $this->postJson('/api/workspace/webhooks', ['name' => ' Битрикс24 ', 'url' => 'https://crm.example.com/shared'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Битрикс24')
            ->assertJsonPath('data.url', 'https://crm.example.com/shared')
            ->assertJsonPath('data.formsCount', 0);
        $id = $created->json('data.id');
        $secret = $created->json('data.secret');
        $this->assertSame(40, strlen($secret));

        $this->patchJson("/api/workspace/webhooks/{$id}", ['name' => 'amoCRM', 'url' => 'https://new.example.com/in'])
            ->assertOk()->assertJsonPath('data.name', 'amoCRM')->assertJsonPath('data.secret', $secret);
        $newSecret = $this->patchJson("/api/workspace/webhooks/{$id}", ['name' => 'amoCRM', 'url' => 'https://new.example.com/in', 'regenerateSecret' => true])
            ->assertOk()->json('data.secret');
        $this->assertNotSame($secret, $newSecret);

        $this->getJson('/api/workspace/webhooks')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.url', 'https://new.example.com/in');
        $this->deleteJson("/api/workspace/webhooks/{$id}")->assertNoContent();
        $this->assertDatabaseCount('workspace_webhooks', 0);
    }

    public function test_integration_needs_a_name_and_a_public_address(): void
    {
        $this->actingAs(User::factory()->create());

        $this->postJson('/api/workspace/webhooks', ['name' => '', 'url' => 'https://crm.example.com/x'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/workspace/webhooks', ['name' => 'CRM', 'url' => 'https://internal.example.com/x'])->assertUnprocessable()->assertJsonValidationErrors('url');
        $this->postJson('/api/workspace/webhooks', ['name' => 'CRM', 'url' => 'http://127.0.0.1/x'])->assertUnprocessable()->assertJsonValidationErrors('url');

        $this->assertDatabaseCount('workspace_webhooks', 0);
    }

    public function test_members_and_other_workspaces_cannot_manage_integrations(): void
    {
        [$admin, $member, $webhook] = $this->workspace();

        $this->actingAs($member);
        $this->getJson('/api/workspace/webhooks')->assertForbidden();
        $this->postJson('/api/workspace/webhooks', ['name' => 'Своя', 'url' => 'https://crm.example.com/x'])->assertForbidden();
        $this->patchJson("/api/workspace/webhooks/{$webhook->id}", ['name' => 'Взлом', 'url' => 'https://crm.example.com/x'])->assertForbidden();
        $this->deleteJson("/api/workspace/webhooks/{$webhook->id}")->assertForbidden();

        $this->actingAs(User::factory()->create());
        $this->getJson('/api/workspace/webhooks')->assertOk()->assertJsonCount(0, 'data');
        $this->patchJson("/api/workspace/webhooks/{$webhook->id}", ['name' => 'Взлом', 'url' => 'https://crm.example.com/x'])->assertNotFound();
        $this->deleteJson("/api/workspace/webhooks/{$webhook->id}")->assertNotFound();

        $this->assertSame('Битрикс24', $webhook->refresh()->name);
    }

    public function test_member_picks_integration_by_name_without_seeing_its_address_or_secret(): void
    {
        [, $member, $webhook, $form] = $this->workspace();
        $foreign = WorkspaceWebhook::factory()->create();
        $this->actingAs($member);

        $settings = $this->getJson("/api/forms/{$form->id}/webhook")
            ->assertOk()
            ->assertJsonPath('integrationId', null)
            ->assertJsonPath('integrations', [['id' => $webhook->id, 'name' => 'Битрикс24']]);
        $this->assertStringNotContainsString($webhook->url, $settings->getContent());
        $this->assertStringNotContainsString($webhook->secret, $settings->getContent());

        $payload = ['url' => null, 'onCompleted' => true, 'onMissed' => true];
        $this->putJson("/api/forms/{$form->id}/webhook", [...$payload, 'integrationId' => $foreign->id])->assertUnprocessable()->assertJsonValidationErrors('integrationId');
        $saved = $this->putJson("/api/forms/{$form->id}/webhook", [...$payload, 'integrationId' => $webhook->id])->assertOk()->assertJsonPath('integrationId', $webhook->id);
        $this->assertStringNotContainsString($webhook->secret, $saved->getContent());
        $this->assertSame($webhook->id, $form->refresh()->workspace_webhook_id);

        // Запрос без поля integrationId (старый клиент) выбор не сбрасывает; null — сбрасывает.
        $this->putJson("/api/forms/{$form->id}/webhook", $payload)->assertOk()->assertJsonPath('integrationId', $webhook->id);
        $this->putJson("/api/forms/{$form->id}/webhook", [...$payload, 'integrationId' => null])->assertOk()->assertJsonPath('integrationId', null);
    }

    public function test_lead_goes_to_the_integration_signed_with_its_secret_and_names_the_form_owner(): void
    {
        Http::fake(['crm.example.com/*' => Http::response('ok', 200)]);
        [, $member, $webhook, $form] = $this->workspace();
        // У формы есть и свой адрес — выбранная интеграция важнее.
        $form->update(['webhook_url' => 'https://crm.example.com/own', 'workspace_webhook_id' => $webhook->id]);
        $lead = Lead::factory()->for($form)->create();

        $delivery = app(WebhookDispatcher::class)->dispatch($lead, WebhookEvent::LeadCompleted);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://crm.example.com/shared'
            && $request->header('X-LeadForm-Signature') === ['sha256='.hash_hmac('sha256', $request->body(), $webhook->secret)]
            && $request['form']['id'] === $form->id
            && $request['form']['owner'] === ['name' => $member->name, 'email' => $member->email]);

        $this->assertSame($webhook->id, $delivery->refresh()->workspace_webhook_id);
        $this->assertNotNull($delivery->delivered_at);
    }

    public function test_form_events_settings_still_apply_and_form_without_any_address_sends_nothing(): void
    {
        Http::fake();
        [, , $webhook, $form] = $this->workspace();
        $lead = Lead::factory()->for($form)->create();
        $dispatcher = app(WebhookDispatcher::class);

        $this->assertNull($dispatcher->dispatch($lead, WebhookEvent::LeadCompleted), 'ни своего адреса, ни интеграции');

        $form->update(['workspace_webhook_id' => $webhook->id, 'webhook_on_missed' => false]);
        $this->assertNull($dispatcher->dispatch($lead->setRelation('form', $form->refresh()), WebhookEvent::LeadMissed), 'событие отключено у формы');

        Http::assertNothingSent();
    }

    public function test_deleting_integration_stops_sending_and_keeps_the_form(): void
    {
        Http::fake();
        [$admin, , $webhook, $form] = $this->workspace();
        $form->update(['workspace_webhook_id' => $webhook->id]);

        $this->actingAs($admin)->getJson('/api/workspace/webhooks')->assertJsonPath('data.0.formsCount', 1);
        $this->deleteJson("/api/workspace/webhooks/{$webhook->id}")->assertNoContent();

        $this->assertNull($form->refresh()->workspace_webhook_id);
        $this->assertNull(app(WebhookDispatcher::class)->dispatch(Lead::factory()->for($form)->create(), WebhookEvent::LeadCompleted));
        Http::assertNothingSent();
    }

    public function test_test_request_and_retry_use_the_integration(): void
    {
        Http::fake(['crm.example.com/*' => Http::response('ok', 200)]);
        [$admin, $member, $webhook, $form] = $this->workspace();
        $form->update(['workspace_webhook_id' => $webhook->id]);

        // Участник отправляет проверку, но адреса интеграции в ответе и журнале не видит.
        $this->actingAs($member)->postJson("/api/forms/{$form->id}/webhook/test")
            ->assertCreated()
            ->assertJsonPath('data.isDelivered', true)
            ->assertJsonPath('data.url', null)
            ->assertJsonPath('data.integration', 'Битрикс24');
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://crm.example.com/shared');
        $this->getJson("/api/forms/{$form->id}/webhook/deliveries")->assertJsonPath('data.0.url', null)->assertJsonPath('data.0.integration', 'Битрикс24');

        // Админ адрес видит.
        $this->actingAs($admin)->getJson("/api/forms/{$form->id}/webhook/deliveries")->assertJsonPath('data.0.url', 'https://crm.example.com/shared');

        // Повтор старой отправки уходит на текущий адрес интеграции.
        Queue::fake([DeliverWebhook::class]);
        $old = $form->deliveries()->create(['event' => WebhookEvent::Test, 'url' => 'https://old.example.com', 'payload' => []]);
        $this->postJson("/api/forms/{$form->id}/webhook/deliveries/{$old->id}/retry")->assertAccepted();
        Queue::assertPushed(DeliverWebhook::class, fn (DeliverWebhook $job): bool => $job->delivery->url === 'https://crm.example.com/shared'
            && $job->delivery->workspace_webhook_id === $webhook->id);
    }
}
