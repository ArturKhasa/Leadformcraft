<?php

namespace Tests\Feature;

use App\Enums\BlockType;
use App\Enums\FormStatus;
use App\Models\Form;
use App\Models\FormBlock;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FormTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_gets_401_from_forms_api(): void
    {
        $this->getJson('/api/forms')->assertUnauthorized();
        $this->postJson('/api/forms')->assertUnauthorized();
    }

    public function test_new_form_starts_with_name_and_phone_blocks(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/forms');

        $response->assertCreated()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.buttonText', 'Отправить')
            ->assertJsonPath('data.blocks.0.type', 'InputFirstName')
            ->assertJsonPath('data.blocks.1.type', 'InputPhone')
            ->assertJsonMissingPath('data.webhookSecret');

        $this->assertDatabaseHas('forms', ['id' => $response->json('data.id'), 'user_id' => $user->id]);
    }

    public function test_list_shows_only_own_forms_of_requested_status_with_counters(): void
    {
        $user = User::factory()->create();
        $active = Form::factory()->for($user)->create();
        Form::factory()->for($user)->archived()->create();
        Form::factory()->create();
        Lead::factory()->for($active)->create();
        Lead::factory()->for($active)->draft()->create();
        $active->views()->create(['created_at' => now()]);

        $this->actingAs($user)->getJson('/api/forms?status=active')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active->id)
            ->assertJsonPath('data.0.leadsCount', 1)
            ->assertJsonPath('data.0.viewsCount', 1)
            ->assertJsonPath('totals', ['active' => 1, 'archive' => 1]);
    }

    public function test_owner_can_update_form_content(): void
    {
        $form = Form::factory()->create();

        $this->actingAs($form->user)->patchJson("/api/forms/{$form->id}", [
            'companyTitle' => 'Ромашка',
            'title' => 'Запись на консультацию',
            'theme' => 'violet',
            'buttonText' => 'Записаться',
            'successUrl' => 'https://t.me/romashka_bot',
            'submitOnce' => true,
            'status' => 'archive',
        ])->assertOk()->assertJsonPath('data.theme', 'violet');

        $form->refresh();
        $this->assertSame('Ромашка', $form->company_title);
        $this->assertSame('Записаться', $form->button_text);
        $this->assertSame('https://t.me/romashka_bot', $form->success_url);
        $this->assertTrue($form->submit_once);
        $this->assertSame(FormStatus::Archive, $form->status);
    }

    public function test_owner_can_move_description_below_the_form(): void
    {
        $form = Form::factory()->create();

        $this->actingAs($form->user)->getJson("/api/forms/{$form->id}")
            ->assertOk()
            ->assertJsonPath('data.descriptionBelowForm', false);

        $this->patchJson("/api/forms/{$form->id}", ['descriptionBelowForm' => true])
            ->assertOk()
            ->assertJsonPath('data.descriptionBelowForm', true);

        $this->patchJson("/api/forms/{$form->id}", ['descriptionBelowForm' => 'ниже'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['descriptionBelowForm']);

        $this->assertTrue($form->refresh()->description_below_form);
    }

    public function test_owner_can_set_and_clear_analytics_counters(): void
    {
        $form = Form::factory()->create();

        $this->actingAs($form->user)->patchJson("/api/forms/{$form->id}", [
            'yandexMetrikaId' => 112928277,
            'vkPixelId' => '3456789',
            'avitoPixelId' => 5826365,
        ])->assertOk()
            ->assertJsonPath('data.yandexMetrikaId', 112928277)
            ->assertJsonPath('data.vkPixelId', 3456789)
            ->assertJsonPath('data.avitoPixelId', 5826365);

        $this->patchJson("/api/forms/{$form->id}", ['yandexMetrikaId' => null])
            ->assertOk()
            ->assertJsonPath('data.yandexMetrikaId', null)
            ->assertJsonPath('data.vkPixelId', 3456789)
            ->assertJsonPath('data.avitoPixelId', 5826365);
    }

    public function test_update_rejects_counter_ids_that_are_not_positive_integers(): void
    {
        $form = Form::factory()->create();

        $this->actingAs($form->user)->patchJson("/api/forms/{$form->id}", [
            'yandexMetrikaId' => '1);alert(1',
            'vkPixelId' => -5,
            'avitoPixelId' => '5826365<script>',
        ])->assertUnprocessable()->assertJsonValidationErrors(['yandexMetrikaId', 'vkPixelId', 'avitoPixelId']);

        $this->assertNull($form->refresh()->yandex_metrika_id);
    }

    public function test_update_rejects_unknown_theme_unsafe_success_url_and_foreign_image(): void
    {
        $form = Form::factory()->create();
        $foreignImage = User::factory()->create()->images()->create(['path' => 'x.png', 'mime_type' => 'image/png', 'size' => 1]);

        $this->actingAs($form->user)->patchJson("/api/forms/{$form->id}", [
            'theme' => 'rainbow',
            'successUrl' => 'javascript:alert(1)',
            'avatarImageId' => $foreignImage->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['theme', 'successUrl', 'avatarImageId']);
    }

    public function test_other_user_gets_403_for_foreign_form(): void
    {
        $form = Form::factory()->create();
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->getJson("/api/forms/{$form->id}")->assertForbidden();
        $this->actingAs($stranger)->patchJson("/api/forms/{$form->id}", ['name' => 'Чужая'])->assertForbidden();
        $this->actingAs($stranger)->deleteJson("/api/forms/{$form->id}")->assertForbidden();
        $this->actingAs($stranger)->getJson("/api/forms/{$form->id}/leads")->assertForbidden();
        $this->actingAs($stranger)->getJson("/api/forms/{$form->id}/webhook")->assertForbidden();

        $this->assertModelExists($form);
    }

    public function test_copy_keeps_content_blocks_and_webhook_but_not_leads_or_views(): void
    {
        $form = Form::factory()->withWebhook()->create([
            'name' => 'Запись', 'title' => 'Запись на урок', 'theme' => 'violet', 'button_text' => 'Записаться', 'status' => 'archive',
            'submit_once' => true, 'yandex_metrika_id' => 112928277,
        ]);
        $question = FormBlock::factory()->for($form)->question()->create(['position' => 1]);
        FormBlock::factory()->for($form)->ofType(BlockType::InputPhone)->create(['position' => 2]);
        Lead::factory()->for($form)->create();
        $form->views()->create(['created_at' => now()]);

        $response = $this->actingAs($form->user)->postJson("/api/forms/{$form->id}/duplicate");

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Запись (копия)')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.title', 'Запись на урок')
            ->assertJsonPath('data.theme', 'violet')
            ->assertJsonPath('data.yandexMetrikaId', 112928277)
            ->assertJsonPath('data.isOwn', true)
            ->assertJsonPath('data.viewsCount', 0)
            ->assertJsonPath('data.leadsCount', 0)
            ->assertJsonCount(2, 'data.blocks')
            ->assertJsonPath('data.blocks.0.data.name', 'Нужна доставка?');

        $copy = Form::findOrFail($response->json('data.id'));
        $this->assertNotSame($form->id, $copy->id);
        $this->assertNotSame($question->id, $response->json('data.blocks.0.id'), 'у блоков копии свои id');
        $this->assertSame([$form->webhook_url, $form->webhook_secret], [$copy->webhook_url, $copy->webhook_secret]);
        $this->assertTrue($copy->submit_once);
        $this->assertSame(0, $copy->leads()->count());

        // Оригинал не изменился.
        $this->assertSame(['Запись', FormStatus::Archive, 2, 1], [$form->refresh()->name, $form->status, $form->blocks()->count(), $form->leads()->count()]);
    }

    public function test_admin_copies_form_of_a_member_to_self_and_stranger_cannot_copy(): void
    {
        $admin = User::factory()->create();
        $member = User::factory()->member($admin->workspace)->create();
        $form = Form::factory()->for($member)->create(['name' => str_repeat('я', 255)]);

        $this->actingAs(User::factory()->create())->postJson("/api/forms/{$form->id}/duplicate")->assertForbidden();
        $this->actingAs(User::factory()->member($admin->workspace)->create())->postJson("/api/forms/{$form->id}/duplicate")->assertForbidden();

        $id = $this->actingAs($admin)->postJson("/api/forms/{$form->id}/duplicate")->assertCreated()->json('data.id');

        $copy = Form::findOrFail($id);
        $this->assertSame([$admin->id, $admin->workspace_id], [$copy->user_id, $copy->workspace_id]);
        $this->assertLessThanOrEqual(255, mb_strlen($copy->name));
        $this->assertStringEndsWith('(копия)', $copy->name);
        $this->assertSame(2, Form::count());
    }

    public function test_owner_can_delete_form(): void
    {
        $form = Form::factory()->create();

        $this->actingAs($form->user)->deleteJson("/api/forms/{$form->id}")->assertNoContent();

        $this->assertModelMissing($form);
    }
}
