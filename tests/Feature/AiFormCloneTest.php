<?php

namespace Tests\Feature;

use App\Enums\BlockType;
use App\Enums\FormStatus;
use App\Models\Form;
use App\Models\FormBlock;
use App\Models\Image;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AiFormCloneTest extends TestCase
{
    use RefreshDatabase;

    private const string CHAT_URL = 'api.openai.com/v1/chat/completions';

    private const string IMAGE_URL = 'api.openai.com/v1/images/generations';

    private const string EDIT_URL = 'api.openai.com/v1/images/edits';

    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.openai.key' => 'sk-test', 'services.openai.proxy' => null]);
        Http::preventStrayRequests();
    }

    public function test_copy_gets_the_changes_of_the_model_and_its_report_while_the_original_stays_intact(): void
    {
        $form = Form::factory()->withWebhook()->create(['name' => 'Йога', 'title' => 'Пробное занятие', 'theme' => 'default', 'button_text' => 'Записаться']);
        FormBlock::factory()->for($form)->create(['position' => 1]);
        FormBlock::factory()->for($form)->ofType(BlockType::InputPhone)->create(['position' => 2]);
        FormBlock::factory()->for($form)->question()->create(['position' => 3]);
        $this->fakeAnswer([
            'summary' => 'Форма переделана под танцы.',
            'done' => ['Убран телефон', 'Добавлена почта'],
            'failed' => ['amoCRM подключить нельзя'],
            'comments' => ['Добавьте обложку'],
            'form' => ['name' => 'Танцы', 'theme' => 'green', 'successUrl' => 'javascript:alert(1)'],
            'blocks' => [
                $this->block('Text', text: "## Расписание\n\n- Пн 18:00\n- Ср 18:00"),
                $this->block('ListOptions', source: 2, question: ['name' => 'Возраст?', 'options' => ['Да', '7–9 лет'], 'canFreeText' => true, 'canSelectSeveralOptions' => false, 'required' => false]),
                $this->block('InputFirstName', source: 0, required: false),
                $this->block('InputEmail'),
                $this->block('InputEmail'),
                $this->block('Images'),
            ],
        ]);

        $response = $this->actingAs($form->user)->postJson("/api/forms/{$form->id}/ai-clone", ['prompt' => 'Переделай под танцы']);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Танцы')
            ->assertJsonPath('data.theme', 'green')
            ->assertJsonPath('data.title', 'Пробное занятие')
            ->assertJsonPath('data.buttonText', 'Записаться')
            ->assertJsonPath('data.successUrl', null)
            ->assertJsonPath('data.isOwn', true)
            ->assertJsonPath('data.blocks.*.type', ['Text', 'ListOptions', 'InputFirstName', 'InputEmail'])
            ->assertJsonPath('data.blocks.0.data.doc.content.0.type', 'heading')
            ->assertJsonPath('data.blocks.0.data.doc.content.1.type', 'bulletList')
            ->assertJsonPath('data.blocks.1.data.name', 'Возраст?')
            ->assertJsonPath('data.blocks.1.data.options.0.id', 'yes')
            ->assertJsonPath('data.blocks.1.data.options.1.label', '7–9 лет')
            ->assertJsonPath('data.blocks.1.data.canFreeText', true)
            ->assertJsonPath('data.blocks.2.data.required', false)
            ->assertJsonPath('report.summary', 'Форма переделана под танцы.')
            ->assertJsonPath('report.done', ['Убран телефон', 'Добавлена почта'])
            ->assertJsonPath('report.failed.0', 'amoCRM подключить нельзя')
            ->assertJsonCount(3, 'report.failed')
            ->assertJsonPath('report.comments', ['Добавьте обложку'])
            ->assertJsonPath('quota', ['enabled' => true, 'limit' => 3, 'remaining' => 2]);

        $copy = Form::findOrFail($response->json('data.id'));
        $this->assertSame($form->webhook_url, $copy->webhook_url);
        $this->assertSame(['Йога', 'default', 3], [$form->refresh()->name, $form->theme, $form->blocks()->count()]);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), self::CHAT_URL)
            && $request->hasHeader('Authorization', 'Bearer sk-test')
            && str_contains($request['messages'][1]['content'], 'Переделай под танцы')
            && str_contains($request['messages'][1]['content'], 'Нужна доставка?'));
    }

    public function test_copy_without_changes_is_named_as_an_ai_copy(): void
    {
        $form = Form::factory()->create(['name' => 'Йога']);
        $this->fakeAnswer(['blocks' => []]);

        $this->actingAs($form->user)->postJson("/api/forms/{$form->id}/ai-clone", ['prompt' => 'Ничего не меняй'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Йога (ИИ-копия)');
    }

    public function test_generated_cover_is_stored_as_image_of_the_user_and_avatar_is_removed(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $avatar = $user->images()->create(['path' => 'images/a.png', 'mime_type' => 'image/png', 'size' => 1]);
        $form = Form::factory()->for($user)->create(['avatar_image_id' => $avatar->id]);
        $this->fakeAnswer(
            ['cover' => ['action' => 'generate', 'prompt' => 'Dance studio'], 'avatar' => ['action' => 'remove', 'prompt' => null], 'blocks' => []],
            Http::response(['data' => [['b64_json' => self::PNG]]]),
        );

        $response = $this->actingAs($user)->postJson("/api/forms/{$form->id}/ai-clone", ['prompt' => 'Нарисуй обложку, убери аватар']);

        $response->assertCreated()->assertJsonPath('data.avatarImageId', null)->assertJsonPath('report.failed', []);
        $cover = Image::findOrFail($response->json('data.coverImageId'));
        $this->assertSame([$user->id, 'image/png'], [$cover->user_id, $cover->mime_type]);
        Storage::disk('local')->assertExists($cover->path);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), self::IMAGE_URL) && $request['prompt'] === 'Dance studio' && $request['size'] === '1536x1024');
    }

    public function test_model_sees_the_cover_of_the_form_and_the_new_cover_is_made_from_it(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        Storage::disk('local')->put('images/banner.png', base64_decode(self::PNG));
        $banner = $user->images()->create(['path' => 'images/banner.png', 'mime_type' => 'image/png', 'size' => 70]);
        $form = Form::factory()->for($user)->create(['cover_image_id' => $banner->id]);
        $this->fakeAnswer(['cover' => ['action' => 'edit', 'prompt' => 'Replace the headline with "Скидка 20%"'], 'blocks' => []]);

        $response = $this->actingAs($user)->postJson("/api/forms/{$form->id}/ai-clone", ['prompt' => 'Поменяй надпись на баннере']);

        $response->assertCreated()->assertJsonPath('report.failed', []);
        $this->assertNotSame($banner->id, $response->json('data.coverImageId'));
        Storage::disk('local')->assertExists(Image::findOrFail($response->json('data.coverImageId'))->path);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), self::CHAT_URL)
            && $request['messages'][1]['content'][1]['image_url']['url'] === 'data:image/png;base64,'.self::PNG
            && str_contains($request['messages'][1]['content'][0]['text'], '"attachedImages":["cover"]'));
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), self::EDIT_URL)
            && $request->isMultipart()
            && str_contains($request->body(), 'Replace the headline with "Скидка 20%"')
            && str_contains($request->body(), base64_decode(self::PNG)));
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), self::IMAGE_URL));
    }

    public function test_copy_keeps_the_cover_and_reports_it_when_image_generation_fails(): void
    {
        $user = User::factory()->create();
        $cover = $user->images()->create(['path' => 'images/c.png', 'mime_type' => 'image/png', 'size' => 1]);
        $form = Form::factory()->for($user)->create(['cover_image_id' => $cover->id]);
        $this->fakeAnswer(['cover' => ['action' => 'generate', 'prompt' => 'Dance studio'], 'blocks' => []], Http::response(status: 500));

        $this->actingAs($user)->postJson("/api/forms/{$form->id}/ai-clone", ['prompt' => 'Нарисуй обложку'])
            ->assertCreated()
            ->assertJsonPath('data.coverImageId', $cover->id)
            ->assertJsonPath('report.failed.0', 'Не удалось сгенерировать обложку — картинка оставлена как в исходной форме.');
    }

    public function test_user_clones_three_times_a_day_and_gets_new_attempts_the_next_day(): void
    {
        $this->travelTo('2026-12-24 10:00:00');
        $form = Form::factory()->create();
        $other = Form::factory()->create();
        $this->fakeAnswer(['blocks' => []]);

        foreach (range(1, 3) as $attempt) {
            $id = $this->actingAs($form->user)->postJson("/api/forms/{$form->id}/ai-clone", ['prompt' => 'Копия'])->assertCreated()->json('data.id');
            // Копия уходит в архив, чтобы следующая поместилась в тариф.
            Form::findOrFail($id)->update(['status' => FormStatus::Archive]);
        }

        $this->actingAs($form->user)->postJson("/api/forms/{$form->id}/ai-clone", ['prompt' => 'Копия'])->assertJsonValidationErrorFor('prompt');
        $this->actingAs($form->user)->getJson('/api/ai-clone')->assertOk()->assertExactJson(['enabled' => true, 'limit' => 3, 'remaining' => 0]);
        $this->assertSame(4, Form::whereBelongsTo($form->user)->count());
        Http::assertSentCount(3);

        // Лимит у каждого пользователя свой.
        $this->actingAs($other->user)->postJson("/api/forms/{$other->id}/ai-clone", ['prompt' => 'Копия'])->assertCreated();

        // Сутки считаются по Москве: 21:00 UTC — уже следующий день.
        $this->travelTo('2026-12-24 21:00:01');
        $this->actingAs($form->user)->postJson("/api/forms/{$form->id}/ai-clone", ['prompt' => 'Копия'])->assertCreated();
    }

    public function test_failed_answer_of_the_model_creates_no_copy_and_spends_no_attempt(): void
    {
        $form = Form::factory()->create();
        Http::fake([self::CHAT_URL => Http::response(['error' => ['message' => 'overloaded']], 500)]);

        $this->actingAs($form->user)->postJson("/api/forms/{$form->id}/ai-clone", ['prompt' => 'Копия'])->assertStatus(502);

        $this->assertSame(1, Form::count());
        $this->actingAs($form->user)->getJson('/api/ai-clone')->assertJsonPath('remaining', 3);
    }

    public function test_copy_that_does_not_fit_the_tariff_is_refused_before_the_model_is_asked(): void
    {
        $form = Form::factory()->create();
        Form::factory()->for($form->user)->create();
        Http::fake();

        $this->actingAs($form->user)->postJson("/api/forms/{$form->id}/ai-clone", ['prompt' => 'Копия'])->assertJsonValidationErrorFor('plan');

        Http::assertNothingSent();
        $this->actingAs($form->user)->getJson('/api/ai-clone')->assertJsonPath('remaining', 3);
    }

    public function test_prompt_is_required_and_limited(): void
    {
        $form = Form::factory()->create();
        Http::fake();

        $this->actingAs($form->user)->postJson("/api/forms/{$form->id}/ai-clone", ['prompt' => ''])->assertJsonValidationErrorFor('prompt');
        $this->actingAs($form->user)->postJson("/api/forms/{$form->id}/ai-clone", ['prompt' => str_repeat('я', 1001)])->assertJsonValidationErrorFor('prompt');

        Http::assertNothingSent();
    }

    public function test_only_those_who_manage_the_form_can_clone_it(): void
    {
        $admin = User::factory()->create();
        $member = User::factory()->member($admin->workspace)->create();
        $form = Form::factory()->for($member)->create();
        $this->fakeAnswer(['blocks' => []]);

        $this->postJson("/api/forms/{$form->id}/ai-clone", ['prompt' => 'Копия'])->assertUnauthorized();
        $this->actingAs(User::factory()->create())->postJson("/api/forms/{$form->id}/ai-clone", ['prompt' => 'Копия'])->assertForbidden();
        $this->actingAs(User::factory()->member($admin->workspace)->create())->postJson("/api/forms/{$form->id}/ai-clone", ['prompt' => 'Копия'])->assertForbidden();
        Http::assertNothingSent();

        $id = $this->actingAs($admin)->postJson("/api/forms/{$form->id}/ai-clone", ['prompt' => 'Копия'])->assertCreated()->json('data.id');

        $this->assertSame([$admin->id, $admin->workspace_id], [Form::findOrFail($id)->user_id, Form::findOrFail($id)->workspace_id]);
    }

    public function test_without_openai_key_cloning_is_disabled(): void
    {
        config(['services.openai.key' => null]);
        $form = Form::factory()->create();
        Http::fake();

        $this->actingAs($form->user)->getJson('/api/ai-clone')->assertOk()->assertJsonPath('enabled', false);
        $this->actingAs($form->user)->postJson("/api/forms/{$form->id}/ai-clone", ['prompt' => 'Копия'])->assertStatus(503);

        Http::assertNothingSent();
        $this->assertSame(1, Form::count());
    }

    /**
     * Ответ модели: недостающие части означают «без изменений».
     *
     * @param  array<string, mixed>  $answer
     */
    private function fakeAnswer(array $answer, mixed $image = null): void
    {
        $keep = ['action' => 'keep', 'prompt' => null];

        Http::fake([
            self::CHAT_URL => Http::response(['choices' => [['message' => ['content' => json_encode([
                'summary' => '', 'done' => [], 'failed' => [], 'comments' => [], 'form' => [], 'cover' => $keep, 'avatar' => $keep, ...$answer,
            ])]]]]),
            self::IMAGE_URL => $image ?? Http::response(status: 500),
            self::EDIT_URL => Http::response(['data' => [['b64_json' => self::PNG]]]),
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $question
     * @return array<string, mixed>
     */
    private function block(string $type, ?int $source = null, ?bool $required = null, ?array $question = null, ?string $text = null): array
    {
        return ['source' => $source, 'type' => $type, 'required' => $required, 'visibility' => null, 'question' => $question, 'text' => $text];
    }
}
