<?php

namespace Tests\Feature;

use App\Models\Form;
use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeadTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_hides_drafts_and_applies_filters(): void
    {
        $form = Form::factory()->create();
        $fromVk = Lead::factory()->for($form)->create(['utm_source' => 'vk', 'name' => 'Anna Ivanova']);
        $missed = Lead::factory()->for($form)->missed()->create(['utm_source' => 'yandex']);
        Lead::factory()->for($form)->draft()->create();
        Lead::factory()->create();

        $this->actingAs($form->user)->getJson("/api/forms/{$form->id}/leads")->assertOk()->assertJsonCount(2, 'data');

        $this->actingAs($form->user)->getJson("/api/forms/{$form->id}/leads?status=missed")
            ->assertJsonPath('data.*.id', [$missed->id]);

        $this->actingAs($form->user)->getJson("/api/forms/{$form->id}/leads?utm_source[]=vk")
            ->assertJsonPath('data.*.id', [$fromVk->id]);

        $this->actingAs($form->user)->getJson("/api/forms/{$form->id}/leads?search=IVANOVA")
            ->assertJsonPath('data.*.id', [$fromVk->id]);
    }

    public function test_filters_list_distinct_values_of_form_leads(): void
    {
        $form = Form::factory()->create();
        Lead::factory()->for($form)->count(2)->create(['utm_source' => 'vk', 'source' => 'vk.com']);
        Lead::factory()->for($form)->draft()->create(['utm_source' => 'draft-only']);

        $this->actingAs($form->user)->getJson("/api/forms/{$form->id}/leads/filters")
            ->assertOk()
            ->assertJsonPath('filters.0', ['type' => 'source', 'title' => 'Источник', 'items' => ['vk.com']])
            ->assertJsonPath('filters.1.items', ['vk']);
    }

    public function test_owner_can_delete_lead_but_not_lead_of_another_form(): void
    {
        $form = Form::factory()->create();
        $lead = Lead::factory()->for($form)->create();
        $foreignLead = Lead::factory()->create();

        $this->actingAs($form->user)->deleteJson("/api/forms/{$form->id}/leads/{$foreignLead->id}")->assertNotFound();
        $this->actingAs($form->user)->deleteJson("/api/forms/{$form->id}/leads/{$lead->id}")->assertNoContent();

        $this->assertModelMissing($lead);
        $this->assertModelExists($foreignLead);
    }

    public function test_analytics_counts_views_leads_and_conversion_for_period(): void
    {
        $this->travelTo('2026-12-03 12:00:00');
        $form = Form::factory()->create();
        $form->views()->createMany(array_fill(0, 4, ['created_at' => now()]));
        $form->views()->create(['created_at' => now()->subDays(40)]);
        Lead::factory()->for($form)->create(['browser' => 'Chrome']);
        Lead::factory()->for($form)->create(['browser' => 'Chrome', 'created_at' => now()->subDay()]);
        Lead::factory()->for($form)->missed()->create();
        Lead::factory()->for($form)->draft()->create();

        $response = $this->actingAs($form->user)->getJson("/api/forms/{$form->id}/analytics?from=2026-12-02&to=2026-12-03");

        $response->assertOk()
            ->assertJsonPath('totals', ['views' => 4, 'leads' => 2, 'missed' => 1, 'conversion' => 50])
            ->assertJsonPath('days', [
                ['date' => '2026-12-02', 'views' => 0, 'leads' => 1, 'missed' => 0],
                ['date' => '2026-12-03', 'views' => 4, 'leads' => 1, 'missed' => 1],
            ]);

        $browsers = collect($response->json('breakdowns'))->firstWhere('type', 'browser');
        $this->assertSame([['value' => 'Chrome', 'count' => 2]], $browsers['items']);
    }
}
