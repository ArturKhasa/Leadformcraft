<?php

namespace Tests\Feature;

use App\Enums\BlockType;
use App\Enums\LeadStatus;
use App\Enums\WebhookEvent;
use App\Jobs\DeliverWebhook;
use App\Models\Form;
use App\Models\FormBlock;
use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PublicFormTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Форма с именем, телефоном и обязательным вопросом.
     *
     * @return array{0: Form, 1: FormBlock, 2: FormBlock, 3: FormBlock}
     */
    private function formWithBlocks(?Form $form = null): array
    {
        $form ??= Form::factory()->create();

        return [
            $form,
            FormBlock::factory()->for($form)->ofType(BlockType::InputFirstName)->create(['position' => 1]),
            FormBlock::factory()->for($form)->ofType(BlockType::InputPhone)->create(['position' => 2]),
            FormBlock::factory()->for($form)->question()->create(['position' => 3]),
        ];
    }

    public function test_visitor_sees_active_form_without_owner_settings(): void
    {
        [$form] = $this->formWithBlocks(Form::factory()->withWebhook()->create(['title' => 'Заявка']));

        $this->getJson("/api/public/forms/{$form->id}")
            ->assertOk()
            ->assertJsonPath('data.title', 'Заявка')
            ->assertJsonCount(3, 'data.blocks')
            ->assertJsonPath('alreadySubmitted', false)
            ->assertJsonMissingPath('data.webhookUrl')
            ->assertJsonMissingPath('data.name');
    }

    public function test_visitor_gets_description_placement_of_the_form(): void
    {
        $form = Form::factory()->create(['description_below_form' => true]);

        $this->getJson("/api/public/forms/{$form->id}")
            ->assertOk()
            ->assertJsonPath('data.descriptionBelowForm', true);
    }

    public function test_visitor_gets_analytics_counters_of_the_form(): void
    {
        $form = Form::factory()->create(['yandex_metrika_id' => 112928277, 'avito_pixel_id' => 5826365]);

        $this->getJson("/api/public/forms/{$form->id}")
            ->assertOk()
            ->assertJsonPath('data.yandexMetrikaId', 112928277)
            ->assertJsonPath('data.vkPixelId', null)
            ->assertJsonPath('data.avitoPixelId', 5826365);
    }

    public function test_archived_form_gets_404(): void
    {
        $form = Form::factory()->archived()->create();

        $this->getJson("/api/public/forms/{$form->id}")->assertNotFound();
        $this->postJson("/api/public/forms/{$form->id}/leads", ['visitorId' => 'v1', 'values' => []])->assertNotFound();
    }

    public function test_view_is_counted(): void
    {
        $form = Form::factory()->create();

        $this->postJson("/api/public/forms/{$form->id}/views", ['visitorId' => 'v1'])->assertNoContent();

        $this->assertDatabaseHas('form_views', ['form_id' => $form->id, 'visitor_id' => 'v1']);
    }

    public function test_submitted_lead_is_stored_and_webhook_is_queued(): void
    {
        Queue::fake([DeliverWebhook::class]);
        [$form, $name, $phone, $question] = $this->formWithBlocks(Form::factory()->withWebhook()->create());

        $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Version/17.0 Mobile/15E148 Safari/604.1')
            ->postJson("/api/public/forms/{$form->id}/leads", [
                'visitorId' => 'visitor-1',
                'privacy' => true,
                'values' => [
                    $name->id => ' Анна ',
                    $phone->id => '8 (999) 123-45-67',
                    $question->id => ['options' => ['yes'], 'freeText' => 'игнорируется'],
                ],
                'meta' => [
                    'referrer' => 'https://vk.com/some',
                    'utm' => ['source' => 'vk', 'campaign' => 'winter'],
                    'timezone' => 'Europe/Moscow',
                ],
            ])->assertCreated();

        $lead = Lead::sole();
        $this->assertSame(LeadStatus::Completed, $lead->status);
        $this->assertSame('Анна', $lead->name);
        $this->assertSame('+79991234567', $lead->phone);
        $this->assertSame('vk.com', $lead->source);
        $this->assertSame('vk', $lead->utm_source);
        $this->assertSame('winter', $lead->utm_campaign);
        $this->assertSame('Смартфон', $lead->platform);
        $this->assertSame('iOS', $lead->os);
        $this->assertSame([
            ['blockId' => $name->id, 'type' => 'InputFirstName', 'label' => 'Имя', 'value' => 'Анна'],
            ['blockId' => $phone->id, 'type' => 'InputPhone', 'label' => 'Номер телефона', 'value' => '+79991234567'],
            ['blockId' => $question->id, 'type' => 'ListOptions', 'label' => 'Нужна доставка?', 'options' => [['id' => 'yes', 'label' => 'Да']], 'freeText' => ''],
        ], $lead->answers);

        Queue::assertPushed(DeliverWebhook::class, function (DeliverWebhook $job) use ($lead): bool {
            return $job->delivery->event === WebhookEvent::LeadCompleted
                && $job->delivery->lead_id === $lead->id
                && $job->delivery->payload['lead']['contacts'] === ['firstName' => 'Анна', 'phone' => '+79991234567']
                && $job->delivery->payload['lead']['answers'][0]['options'] === ['Да'];
        });
    }

    public function test_lead_without_webhook_url_queues_nothing(): void
    {
        Queue::fake([DeliverWebhook::class]);
        $form = Form::factory()->create();

        $this->postJson("/api/public/forms/{$form->id}/leads", ['visitorId' => 'v1', 'privacy' => true, 'values' => []])
            ->assertCreated();

        Queue::assertNothingPushed();
    }

    public function test_submit_with_invalid_answers_gets_422(): void
    {
        [$form, $name, $phone, $question] = $this->formWithBlocks();

        $this->postJson("/api/public/forms/{$form->id}/leads", [
            'visitorId' => 'visitor-1',
            'values' => [
                $name->id => '',
                $phone->id => '12',
                $question->id => ['options' => ['yes', 'no'], 'freeText' => ''],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors([
            "values.{$name->id}" => 'Обязательное поле.',
            "values.{$phone->id}" => 'Неверный формат, пример: +79991234567.',
            "values.{$question->id}.options",
            'privacy' => 'Подтвердите согласие на обработку персональных данных.',
        ]);

        $this->assertDatabaseEmpty('leads');
    }

    public function test_required_question_needs_an_answer(): void
    {
        [$form, $name, $phone, $question] = $this->formWithBlocks();

        $this->postJson("/api/public/forms/{$form->id}/leads", [
            'visitorId' => 'visitor-1',
            'privacy' => true,
            'values' => [
                $name->id => 'Анна',
                $phone->id => '+79991234567',
                $question->id => ['options' => ['unknown'], 'freeText' => ''],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors("values.{$question->id}.options.0");

        $this->postJson("/api/public/forms/{$form->id}/leads", [
            'visitorId' => 'visitor-1',
            'privacy' => true,
            'values' => [
                $name->id => 'Анна',
                $phone->id => '+79991234567',
                $question->id => ['options' => [], 'freeText' => ''],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors(["values.{$question->id}" => 'Выберите вариант ответа.']);
    }

    public function test_hidden_and_optional_fields_do_not_block_submit(): void
    {
        $form = Form::factory()->create(['privacy_enabled' => false]);
        FormBlock::factory()->for($form)->ofType(BlockType::InputEmail, ['visibility' => 'hidden'])->create();
        FormBlock::factory()->for($form)->ofType(BlockType::InputCity, ['required' => false])->create(['position' => 2]);

        $this->postJson("/api/public/forms/{$form->id}/leads", ['visitorId' => 'v1', 'values' => []])->assertCreated();
    }

    public function test_draft_is_saved_and_becomes_the_completed_lead(): void
    {
        [$form, $name, $phone, $question] = $this->formWithBlocks();

        $this->putJson("/api/public/forms/{$form->id}/draft", [
            'visitorId' => 'visitor-1',
            'values' => [$name->id => 'Анна', $phone->id => '+7999'],
        ])->assertNoContent();

        $draft = Lead::sole();
        $this->assertSame(LeadStatus::Draft, $draft->status);
        $this->assertSame('+7999', $draft->phone);

        $this->postJson("/api/public/forms/{$form->id}/leads", [
            'visitorId' => 'visitor-1',
            'privacy' => true,
            'values' => [$name->id => 'Анна', $phone->id => '+79991234567', $question->id => ['options' => ['no']]],
        ])->assertCreated()->assertJsonPath('id', $draft->id);

        $this->assertSame(LeadStatus::Completed, Lead::sole()->status);
    }

    public function test_empty_draft_is_not_stored(): void
    {
        [$form, $name] = $this->formWithBlocks();

        $this->putJson("/api/public/forms/{$form->id}/draft", ['visitorId' => 'v1', 'values' => [$name->id => '']])
            ->assertNoContent();

        $this->assertDatabaseEmpty('leads');
    }

    public function test_submit_once_form_refuses_second_lead_with_409(): void
    {
        $form = Form::factory()->submitOnce()->create(['privacy_enabled' => false]);
        $phone = FormBlock::factory()->for($form)->ofType(BlockType::InputPhone)->create();
        Lead::factory()->for($form)->create(['visitor_id' => 'first', 'phone' => '+79991234567']);

        $this->postJson("/api/public/forms/{$form->id}/leads", ['visitorId' => 'first', 'values' => [$phone->id => '+79990000001']])
            ->assertConflict();
        $this->postJson("/api/public/forms/{$form->id}/leads", ['visitorId' => 'second', 'values' => [$phone->id => '+79991234567']])
            ->assertConflict();
        $this->getJson("/api/public/forms/{$form->id}?visitorId=first")->assertJsonPath('alreadySubmitted', true);

        $this->postJson("/api/public/forms/{$form->id}/leads", ['visitorId' => 'third', 'values' => [$phone->id => '+79990000003']])
            ->assertCreated();

        $this->assertDatabaseCount('leads', 2);
    }
}
