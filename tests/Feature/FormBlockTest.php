<?php

namespace Tests\Feature;

use App\Enums\BlockType;
use App\Models\Form;
use App\Models\FormBlock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FormBlockTest extends TestCase
{
    use RefreshDatabase;

    public function test_blocks_are_appended_and_contact_fields_are_not_duplicated(): void
    {
        $form = Form::factory()->create();
        FormBlock::factory()->for($form)->ofType(BlockType::InputEmail)->create(['position' => 1]);

        $this->actingAs($form->user)->postJson("/api/forms/{$form->id}/blocks", [
            'types' => ['InputEmail', 'InputCity', 'ListOptions', 'ListOptions'],
        ])->assertOk()->assertJsonPath('data.*.type', ['InputEmail', 'InputCity', 'ListOptions', 'ListOptions']);
    }

    public function test_unknown_block_type_gets_422(): void
    {
        $form = Form::factory()->create();

        $this->actingAs($form->user)->postJson("/api/forms/{$form->id}/blocks", ['types' => ['Script']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('types.0');
    }

    public function test_question_block_can_be_configured(): void
    {
        $block = FormBlock::factory()->question()->create();

        $this->actingAs($block->form->user)->patchJson("/api/forms/{$block->form_id}/blocks/{$block->id}", [
            'data' => [
                'name' => 'Как дела?',
                'options' => [['id' => 'a', 'label' => 'Хорошо', 'imageId' => null]],
                'canFreeText' => true,
                'canSelectSeveralOptions' => false,
                'optionsWithImages' => false,
                'required' => false,
                'injected' => 'x',
            ],
        ])->assertOk();

        $this->assertEquals([
            'name' => 'Как дела?',
            'options' => [['id' => 'a', 'label' => 'Хорошо', 'imageId' => null]],
            'canFreeText' => true,
            'canSelectSeveralOptions' => false,
            'optionsWithImages' => false,
            'required' => false,
        ], $block->refresh()->data);
    }

    public function test_text_block_drops_unsafe_links_and_unknown_nodes(): void
    {
        $block = FormBlock::factory()->ofType(BlockType::Text)->create();

        $this->actingAs($block->form->user)->patchJson("/api/forms/{$block->form_id}/blocks/{$block->id}", [
            'data' => ['doc' => ['type' => 'doc', 'content' => [
                ['type' => 'script', 'content' => [['type' => 'text', 'text' => 'alert(1)']]],
                ['type' => 'paragraph', 'content' => [
                    ['type' => 'text', 'text' => 'жирный', 'marks' => [['type' => 'bold'], ['type' => 'onclick']]],
                    ['type' => 'text', 'text' => 'плохая', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'javascript:alert(1)']]]],
                    ['type' => 'text', 'text' => 'сайт', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'https://example.com', 'onclick' => 'x']]]],
                ]],
            ]]],
        ])->assertOk();

        $this->assertSame(['doc' => ['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [
                ['type' => 'text', 'text' => 'жирный', 'marks' => [['type' => 'bold']]],
                ['type' => 'text', 'text' => 'плохая'],
                ['type' => 'text', 'text' => 'сайт', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'https://example.com']]]],
            ]],
        ]]], $block->refresh()->data);
    }

    public function test_blocks_can_be_reordered(): void
    {
        $form = Form::factory()->create();
        $first = FormBlock::factory()->for($form)->create(['position' => 1]);
        $second = FormBlock::factory()->for($form)->ofType(BlockType::InputPhone)->create(['position' => 2]);

        $this->actingAs($form->user)->postJson("/api/forms/{$form->id}/blocks/reorder", ['ids' => [$second->id, $first->id]])
            ->assertOk()
            ->assertJsonPath('data.*.id', [$second->id, $first->id]);
    }

    public function test_reorder_with_incomplete_list_gets_422(): void
    {
        $form = Form::factory()->create();
        $first = FormBlock::factory()->for($form)->create(['position' => 1]);
        FormBlock::factory()->for($form)->ofType(BlockType::InputPhone)->create(['position' => 2]);

        $this->actingAs($form->user)->postJson("/api/forms/{$form->id}/blocks/reorder", ['ids' => [$first->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ids');
    }

    public function test_block_of_another_form_gets_404(): void
    {
        $form = Form::factory()->create();
        $foreignBlock = FormBlock::factory()->create();

        $this->actingAs($form->user)->deleteJson("/api/forms/{$form->id}/blocks/{$foreignBlock->id}")->assertNotFound();

        $this->assertModelExists($foreignBlock);
    }

    public function test_owner_can_delete_block(): void
    {
        $block = FormBlock::factory()->create();

        $this->actingAs($block->form->user)->deleteJson("/api/forms/{$block->form_id}/blocks/{$block->id}")->assertNoContent();

        $this->assertModelMissing($block);
    }
}
