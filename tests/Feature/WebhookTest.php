<?php

namespace Tests\Feature;

use App\Enums\LeadStatus;
use App\Enums\WebhookEvent;
use App\Jobs\DeliverWebhook;
use App\Models\Form;
use App\Models\Lead;
use App\Models\WebhookDelivery;
use App\Rules\PublicUrl;
use App\Support\WebhookDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class WebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        PublicUrl::resolveHostsUsing(fn (string $host): array => match ($host) {
            'crm.example.com' => ['93.184.216.34'],
            'internal.example.com' => ['10.0.0.5'],
            default => [],
        });
    }

    protected function tearDown(): void
    {
        PublicUrl::resolveHostsUsing(null);

        parent::tearDown();
    }

    public function test_owner_can_save_webhook_settings(): void
    {
        $form = Form::factory()->create();
        $secret = $form->webhook_secret;

        $this->actingAs($form->user)->putJson("/api/forms/{$form->id}/webhook", [
            'url' => 'https://crm.example.com/hook',
            'onCompleted' => true,
            'onMissed' => false,
        ])->assertOk()->assertExactJson([
            'url' => 'https://crm.example.com/hook',
            'secret' => $secret,
            'onCompleted' => true,
            'onMissed' => false,
            'integrationId' => null,
            'integrations' => [],
        ]);

        $this->assertSame('https://crm.example.com/hook', $form->refresh()->webhook_url);
        $this->assertFalse($form->webhook_on_missed);
    }

    #[TestWith(['http://127.0.0.1/hook'])]
    #[TestWith(['http://169.254.169.254/latest/meta-data'])]
    #[TestWith(['https://internal.example.com/hook'])]
    #[TestWith(['https://unresolvable.example.com/hook'])]
    #[TestWith(['ftp://crm.example.com/hook'])]
    #[TestWith(['https://user:pass@crm.example.com/hook'])]
    public function test_webhook_url_must_be_public_http_address(string $url): void
    {
        $form = Form::factory()->create();

        $this->actingAs($form->user)->putJson("/api/forms/{$form->id}/webhook", [
            'url' => $url,
            'onCompleted' => true,
            'onMissed' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('url');

        $this->assertNull($form->refresh()->webhook_url);
    }

    public function test_delivery_is_signed_with_form_secret_and_recorded(): void
    {
        Http::fake(['crm.example.com/*' => Http::response('ok', 200)]);
        $form = Form::factory()->withWebhook()->create();
        $lead = Lead::factory()->for($form)->create();

        $delivery = app(WebhookDispatcher::class)->dispatch($lead, WebhookEvent::LeadCompleted);

        Http::assertSent(function (Request $request) use ($form, $delivery): bool {
            return $request->url() === 'https://crm.example.com/hook'
                && $request->header('X-LeadForm-Event') === ['lead.completed']
                && $request->header('X-LeadForm-Delivery') === [$delivery->id]
                && $request->header('X-LeadForm-Signature') === ['sha256='.hash_hmac('sha256', $request->body(), $form->webhook_secret)]
                && $request['lead']['id'] === $delivery->lead_id;
        });

        $delivery->refresh();
        $this->assertSame(200, $delivery->status_code);
        $this->assertSame(1, $delivery->attempts);
        $this->assertNotNull($delivery->delivered_at);
    }

    public function test_failed_delivery_keeps_the_error(): void
    {
        Http::fake(['crm.example.com/*' => Http::response('boom', 500)]);
        $form = Form::factory()->withWebhook()->create();

        $delivery = app(WebhookDispatcher::class)->dispatch(Lead::factory()->for($form)->create(), WebhookEvent::LeadCompleted);

        $delivery->refresh();
        $this->assertSame(500, $delivery->status_code);
        $this->assertSame('boom', $delivery->response_body);
        $this->assertSame('Сервер ответил кодом 500.', $delivery->error);
        $this->assertNull($delivery->delivered_at);
    }

    public function test_delivery_to_address_that_became_private_is_not_sent(): void
    {
        Http::fake();
        $form = Form::factory()->withWebhook('https://internal.example.com/hook')->create();

        $delivery = app(WebhookDispatcher::class)->dispatch(Lead::factory()->for($form)->create(), WebhookEvent::LeadCompleted);

        Http::assertNothingSent();
        $this->assertSame('Адрес недоступен для отправки.', $delivery->refresh()->error);
    }

    public function test_event_disabled_in_settings_is_not_dispatched(): void
    {
        Queue::fake([DeliverWebhook::class]);
        $form = Form::factory()->withWebhook()->create(['webhook_on_missed' => false]);

        $delivery = app(WebhookDispatcher::class)->dispatch(Lead::factory()->for($form)->missed()->create(), WebhookEvent::LeadMissed);

        $this->assertNull($delivery);
        Queue::assertNothingPushed();
    }

    public function test_test_request_sends_sample_lead_and_returns_result(): void
    {
        Http::fake(['crm.example.com/*' => Http::response('accepted', 202)]);
        $form = Form::factory()->withWebhook()->create();

        $this->actingAs($form->user)->postJson("/api/forms/{$form->id}/webhook/test")
            ->assertCreated()
            ->assertJsonPath('data.event', 'test')
            ->assertJsonPath('data.statusCode', 202)
            ->assertJsonPath('data.isDelivered', true);

        Http::assertSent(fn (Request $request): bool => $request['event'] === 'test' && $request['form']['id'] === $form->id);
        $this->assertDatabaseEmpty('leads');
    }

    public function test_test_request_without_url_gets_422(): void
    {
        $form = Form::factory()->create();

        $this->actingAs($form->user)->postJson("/api/forms/{$form->id}/webhook/test")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('url');
    }

    public function test_delivery_can_be_retried_by_owner(): void
    {
        Queue::fake([DeliverWebhook::class]);
        $form = Form::factory()->withWebhook()->create();
        $delivery = $form->deliveries()->create(['event' => WebhookEvent::Test, 'url' => 'https://old.example.com', 'payload' => []]);

        $this->actingAs($form->user)->postJson("/api/forms/{$form->id}/webhook/deliveries/{$delivery->id}/retry")
            ->assertAccepted();

        Queue::assertPushed(DeliverWebhook::class, fn (DeliverWebhook $job): bool => $job->delivery->is($delivery)
            && $job->delivery->url === 'https://crm.example.com/hook');
    }

    public function test_abandoned_drafts_become_missed_leads_and_notify_webhook(): void
    {
        Queue::fake([DeliverWebhook::class]);
        $form = Form::factory()->withWebhook()->create();
        $abandoned = Lead::factory()->for($form)->draft()->create(['updated_at' => now()->subMinutes(31)]);
        $fresh = Lead::factory()->for($form)->draft()->create(['updated_at' => now()->subMinutes(5)]);

        $this->artisan('leads:mark-missed')->assertSuccessful();

        $this->assertSame(LeadStatus::Missed, $abandoned->refresh()->status);
        $this->assertNotNull($abandoned->missed_at);
        $this->assertSame(LeadStatus::Draft, $fresh->refresh()->status);
        $this->assertSame(WebhookEvent::LeadMissed, WebhookDelivery::sole()->event);
        Queue::assertPushed(DeliverWebhook::class, 1);
    }
}
