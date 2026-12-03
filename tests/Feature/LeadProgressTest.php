<?php

namespace Tests\Feature;

use App\Enums\BlockType;
use App\Enums\WebhookEvent;
use App\Models\Form;
use App\Models\FormBlock;
use App\Models\Lead;
use App\Support\LeadProgress;
use App\Support\WebhookPayload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeadProgressTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Форма: вопрос, текст, имя, скрытый город, телефон.
     *
     * @return array{0: Form, 1: FormBlock, 2: FormBlock, 3: FormBlock}
     */
    private function form(): array
    {
        $form = Form::factory()->create();
        $question = FormBlock::factory()->for($form)->question()->create(['position' => 1]);
        FormBlock::factory()->for($form)->ofType(BlockType::Text)->create(['position' => 2]);
        $name = FormBlock::factory()->for($form)->ofType(BlockType::InputFirstName)->create(['position' => 3]);
        FormBlock::factory()->for($form)->ofType(BlockType::InputCity, ['visibility' => 'hidden'])->create(['position' => 4]);
        $phone = FormBlock::factory()->for($form)->ofType(BlockType::InputPhone)->create(['position' => 5]);

        return [$form, $question, $name, $phone];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function answers(FormBlock ...$blocks): array
    {
        return array_map(fn (FormBlock $block): array => ['blockId' => $block->id, 'type' => $block->type->value, 'label' => $block->label(), 'value' => 'x'], $blocks);
    }

    public function test_visitor_stopped_at_first_empty_field_after_the_last_filled_one(): void
    {
        [$form, $question, $name, $phone] = $this->form();
        $progress = new LeadProgress($form->load('blocks'));

        $this->assertSame($question->id, $progress->stoppedAt([])['blockId'], 'ничего не ввёл — первое поле');
        $this->assertSame(['blockId' => $name->id, 'label' => 'Имя'], $progress->stoppedAt($this->answers($question)));
        $this->assertSame($phone->id, $progress->stoppedAt($this->answers($question, $name))['blockId'], 'скрытое поле и текст пропускаются');
        $this->assertSame($phone->id, $progress->stoppedAt($this->answers($name))['blockId'], 'пропущенный вопрос не считается местом остановки');
        $this->assertNull($progress->stoppedAt($this->answers($question, $name, $phone)), 'заполнил всё');
        $this->assertNull($progress->stoppedAt($this->answers($phone)), 'последнее поле заполнено');
    }

    public function test_leads_list_and_webhook_show_where_a_missed_lead_stopped(): void
    {
        [$form, $question, $name] = $this->form();
        $missed = Lead::factory()->for($form)->missed()->create(['answers' => $this->answers($question)]);
        Lead::factory()->for($form)->create(['answers' => $this->answers($question)]);

        $response = $this->actingAs($form->user)->getJson("/api/forms/{$form->id}/leads?status=missed");

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.started', true)
            ->assertJsonPath('data.0.stoppedAt', ['blockId' => $name->id, 'label' => 'Имя']);

        $this->getJson("/api/forms/{$form->id}/leads?status=completed")->assertJsonPath('data.0.stoppedAt', null);

        $payload = WebhookPayload::forLead(WebhookEvent::LeadMissed, $missed->load('form'));
        $this->assertSame(['blockId' => $name->id, 'label' => 'Имя'], $payload['lead']['stoppedAt']);
        $this->assertTrue($payload['lead']['started']);
    }

    public function test_analytics_funnel_counts_filled_and_abandoned_fields(): void
    {
        $this->travelTo('2026-12-03 12:00:00');
        [$form, $question, $name, $phone] = $this->form();

        // Пять посетителей: один открывал форму дважды, один без идентификатора.
        foreach (['a', 'a', 'b', 'c', 'd', null] as $visitor) {
            $form->views()->create(['visitor_id' => $visitor, 'created_at' => now()]);
        }

        Lead::factory()->for($form)->create(['answers' => $this->answers($question, $name, $phone)]);
        Lead::factory()->for($form)->create(['answers' => $this->answers($name, $phone)]);
        Lead::factory()->for($form)->missed()->create(['answers' => $this->answers($question)]);
        Lead::factory()->for($form)->draft()->create(['answers' => $this->answers($question, $name)]);
        Lead::factory()->for($form)->missed()->create(['answers' => $this->answers($question, $name, $phone)]);
        // Не входят в воронку по полям: открыл в MAX и ушёл; заявка вне периода.
        Lead::factory()->for($form)->missed()->create(['started' => false]);
        Lead::factory()->for($form)->create(['answers' => $this->answers($question), 'created_at' => now()->subDays(60)]);

        $response = $this->actingAs($form->user)->getJson("/api/forms/{$form->id}/analytics?from=2026-12-01&to=2026-12-03");

        $response->assertOk()
            ->assertJsonPath('totals.missed', 2)
            ->assertJsonPath('funnel.visitors', 5)
            ->assertJsonPath('funnel.started', 5)
            ->assertJsonPath('funnel.completed', 2)
            ->assertJsonPath('funnel.stoppedBeforeSubmit', 1)
            ->assertJsonPath('funnel.steps', [
                ['blockId' => $question->id, 'label' => 'Нужна доставка?', 'filled' => 4, 'stopped' => 0],
                ['blockId' => $name->id, 'label' => 'Имя', 'filled' => 4, 'stopped' => 1],
                ['blockId' => $phone->id, 'label' => 'Номер телефона', 'filled' => 3, 'stopped' => 1],
            ]);
    }
}
