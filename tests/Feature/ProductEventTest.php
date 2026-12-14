<?php

namespace Tests\Feature;

use App\Enums\BlockType;
use App\Enums\ProductEventName;
use App\Jobs\SendMetrikaConversion;
use App\Models\Form;
use App\Models\FormBlock;
use App\Models\Lead;
use App\Models\ProductEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProductEventTest extends TestCase
{
    use RefreshDatabase;

    private function submitLead(Form $form, string $visitorId): void
    {
        $block = $form->blocks()->first() ?? FormBlock::factory()->for($form)->ofType(BlockType::InputFirstName)->create(['position' => 1]);

        $this->postJson("/api/public/forms/{$form->id}/leads", ['visitorId' => $visitorId, 'values' => [$block->id => 'Анна']])->assertCreated();
    }

    public function test_browser_reports_a_step_made_in_a_form(): void
    {
        $form = Form::factory()->create();

        $this->actingAs($form->user)->postJson('/api/events', ['name' => 'link_copied', 'formId' => $form->id])->assertNoContent();

        $event = ProductEvent::sole();
        $this->assertSame(ProductEventName::LinkCopied, $event->name);
        $this->assertSame([$form->user_id, $form->id, $form->workspace_id], [$event->user_id, $event->form_id, $event->workspace_id]);
    }

    public function test_browser_reports_a_step_without_a_form(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/events', ['name' => 'tariff_opened'])->assertNoContent();

        $this->assertDatabaseHas('product_events', ['user_id' => $user->id, 'name' => 'tariff_opened', 'form_id' => null, 'workspace_id' => $user->workspace_id]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function namesTheBrowserMayNotReport(): array
    {
        return ['recorded by the server' => ['first_lead'], 'unknown' => ['anything']];
    }

    #[DataProvider('namesTheBrowserMayNotReport')]
    public function test_browser_cannot_report_other_steps(string $name): void
    {
        $this->actingAs(User::factory()->create())->postJson('/api/events', ['name' => $name])->assertJsonValidationErrorFor('name');

        $this->assertDatabaseCount('product_events', 0);
    }

    public function test_step_cannot_be_reported_for_a_form_of_another_workspace(): void
    {
        $form = Form::factory()->create();

        $this->actingAs(User::factory()->create())->postJson('/api/events', ['name' => 'share_opened', 'formId' => $form->id])->assertForbidden();

        $this->assertDatabaseCount('product_events', 0);
    }

    public function test_guest_cannot_report_a_step(): void
    {
        $this->postJson('/api/events', ['name' => 'tariff_opened'])->assertUnauthorized();
    }

    public function test_creating_a_form_is_recorded(): void
    {
        $user = User::factory()->create();

        $id = $this->actingAs($user)->postJson('/api/forms')->assertCreated()->json('data.id');

        $this->assertDatabaseHas('product_events', ['user_id' => $user->id, 'name' => 'form_created', 'form_id' => $id]);
    }

    public function test_only_the_first_lead_of_a_workspace_is_recorded_for_the_author_of_the_form(): void
    {
        $form = Form::factory()->create(['privacy_enabled' => false]);

        $this->submitLead($form, 'visitor-1');
        $this->submitLead($form, 'visitor-2');

        $event = ProductEvent::sole();
        $this->assertSame(ProductEventName::FirstLead, $event->name);
        $this->assertSame([$form->user_id, $form->id], [$event->user_id, $event->form_id]);
    }

    public function test_lead_in_a_workspace_that_already_has_leads_is_not_the_first(): void
    {
        $owner = User::factory()->create();
        Lead::factory()->for(Form::factory()->for($owner))->create();

        $this->submitLead(Form::factory()->for($owner)->create(['privacy_enabled' => false]), 'visitor-1');

        $this->assertDatabaseCount('product_events', 0);
    }

    public function test_starting_a_payment_is_recorded(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/workspace/tariff/payments', ['plan' => 'start', 'days' => 30])->assertCreated();

        $this->assertDatabaseHas('product_events', ['user_id' => $user->id, 'name' => 'payment_started']);
    }

    public function test_metrika_gets_a_goal_only_when_the_step_is_made_for_the_first_time(): void
    {
        config(['services.yandex_metrika.token' => 'metrika-token', 'services.yandex_metrika.counter_id' => '555']);
        Queue::fake([SendMetrikaConversion::class]);
        $user = User::factory()->create(['yclid' => '998877']);

        $this->actingAs($user)->postJson('/api/events', ['name' => 'link_copied'])->assertNoContent();
        $this->actingAs($user)->postJson('/api/events', ['name' => 'link_copied'])->assertNoContent();
        $this->actingAs($user)->postJson('/api/events', ['name' => 'share_opened'])->assertNoContent();

        Queue::assertPushed(SendMetrikaConversion::class, 1);
        Queue::assertPushed(SendMetrikaConversion::class, fn (SendMetrikaConversion $job): bool => $job->user->is($user) && $job->goal === 'form_shared');
    }
}
