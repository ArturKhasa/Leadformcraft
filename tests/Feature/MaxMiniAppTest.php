<?php

namespace Tests\Feature;

use App\Enums\BlockType;
use App\Enums\LeadStatus;
use App\Enums\WebhookEvent;
use App\Models\Form;
use App\Models\FormBlock;
use App\Models\Lead;
use App\Models\MaxBot;
use App\Models\User;
use App\Support\Max\MaxInitData;
use App\Support\Social\LaunchResolver;
use App\Support\WebhookPayload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MaxMiniAppTest extends TestCase
{
    use RefreshDatabase;

    private const string TOKEN = 'f9LHodD0cOL-test-token-5fDqoT1xyz';

    /**
     * Данные запуска в том виде, в каком их присылает MAX: значения закодированы, подпись — по раскодированным.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function initData(array $overrides = [], string $token = self::TOKEN): string
    {
        $params = [
            'auth_date' => (string) now()->timestamp,
            'chat' => json_encode(['id' => 400925130, 'type' => 'DIALOG']),
            'ip' => '192.168.0.1',
            'query_id' => 'afb277bd-bea6-4a57-9904-7920c55d530a',
            'user' => json_encode([
                'id' => 7827816, 'first_name' => 'Артур', 'last_name' => 'Хасаханов', 'username' => null,
                'language_code' => 'ru', 'photo_url' => null,
            ], JSON_UNESCAPED_UNICODE),
            ...$overrides,
        ];

        ksort($params, SORT_STRING);
        $checkString = implode("\n", array_map(fn ($key, $value) => "{$key}={$value}", array_keys($params), $params));
        $hash = hash_hmac('sha256', $checkString, hash_hmac('sha256', $token, 'WebAppData', true));

        // Порядок параметров в строке произвольный: проверка не должна от него зависеть.
        return collect([...array_reverse($params, true), 'hash' => $hash])
            ->map(fn ($value, $key) => $key.'='.rawurlencode($value))
            ->implode('&');
    }

    /**
     * @return array{0: Form, 1: MaxBot, 2: FormBlock, 3: FormBlock}
     */
    private function formWithBot(array $formAttributes = []): array
    {
        $form = Form::factory()->create($formAttributes);
        $bot = MaxBot::factory()->for($form->user)->create(['token' => self::TOKEN, 'username' => 'romashka_bot']);

        return [
            $form,
            $bot,
            FormBlock::factory()->for($form)->ofType(BlockType::InputFirstName)->create(['position' => 1]),
            FormBlock::factory()->for($form)->ofType(BlockType::InputPhone)->create(['position' => 2]),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function maxHeaders(string $initData): array
    {
        return [LaunchResolver::MAX_HEADER => $initData];
    }

    public function test_signature_is_verified_as_documented_by_max(): void
    {
        $launch = MaxInitData::verify($this->initData(['start_param' => 'promo_summer2025']), self::TOKEN, 3600);

        $this->assertNotNull($launch);
        $this->assertSame(7827816, $launch->userId);
        $this->assertSame('Артур Хасаханов', $launch->fullName());
        $this->assertSame(400925130, $launch->chatId);
        $this->assertSame('promo_summer2025', $launch->startParam);
        $this->assertNull($launch->username);
    }

    public function test_tampered_foreign_expired_or_malformed_launch_data_is_rejected(): void
    {
        $valid = $this->initData();

        $this->assertNull(MaxInitData::verify(str_replace('7827816', '7827817', $valid), self::TOKEN, 3600), 'изменённые данные');
        $this->assertNull(MaxInitData::verify($valid, 'another-bot-token', 3600), 'подпись другого бота');
        $this->assertNull(MaxInitData::verify($this->initData(['auth_date' => (string) now()->subHours(2)->timestamp]), self::TOKEN, 3600), 'устаревшие данные');
        $this->assertNull(MaxInitData::verify($valid.'&hash=00', self::TOKEN, 3600), 'повтор параметра');
        $this->assertNull(MaxInitData::verify('hash=abc', self::TOKEN, 3600), 'нет данных');
        $this->assertNull(MaxInitData::verify('', self::TOKEN, 3600), 'пустая строка');
        $this->assertNull(MaxInitData::verify($this->initData(['user' => '{"id":"7827816"}']), self::TOKEN, 3600), 'id не число');
    }

    public function test_owner_connects_bot_by_token_and_token_is_never_returned(): void
    {
        Http::fake(['platform-api2.max.ru/me' => Http::response([
            'user_id' => 451501089607, 'first_name' => 'Ромашка', 'username' => 'id451501089607_bot', 'is_bot' => true,
        ])]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/max-bots', ['token' => ' '.self::TOKEN.' ']);

        $response->assertCreated()
            ->assertJsonPath('data.username', 'id451501089607_bot')
            ->assertJsonPath('data.name', 'Ромашка')
            ->assertJsonPath('data.miniAppUrl', url('/max/id451501089607_bot'))
            ->assertJsonMissingPath('data.token');
        $this->assertStringNotContainsString(self::TOKEN, $response->getContent());

        Http::assertSent(fn (HttpRequest $request) => $request->hasHeader('Authorization', self::TOKEN));

        $bot = MaxBot::sole();
        $this->assertSame(self::TOKEN, $bot->token);
        $this->assertStringNotContainsString(self::TOKEN, $bot->getRawOriginal('token'), 'токен хранится зашифрованным');

        $form = Form::factory()->for($user)->create(['name' => 'Запись']);
        Form::factory()->for($user)->create(['status' => 'archive']);
        Form::factory()->create();

        $this->getJson('/api/max-bots')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonMissingPath('data.0.token')
            ->assertJsonPath('canManage', true)
            ->assertJsonPath('forms', [['id' => $form->id, 'name' => 'Запись']]);
    }

    public function test_connecting_own_bot_again_updates_token_instead_of_duplicating(): void
    {
        Http::fake(['platform-api2.max.ru/me' => Http::response(['user_id' => 55, 'first_name' => 'Бот', 'username' => 'my_bot', 'is_bot' => true])]);
        $bot = MaxBot::factory()->create(['max_user_id' => 55, 'username' => 'my_bot', 'token' => 'old-token']);

        $this->actingAs($bot->user)->postJson('/api/max-bots', ['token' => 'new-token'])->assertOk();

        $this->assertSame('new-token', MaxBot::sole()->token);
    }

    public function test_rejected_token_and_bot_of_another_account_get_422(): void
    {
        Http::fake(['platform-api2.max.ru/me' => Http::sequence()
            ->push(['code' => 'verify.token', 'message' => 'Invalid access_token'], 401)
            ->push(['user_id' => 55, 'first_name' => 'Бот', 'username' => 'taken_bot', 'is_bot' => true]),
        ]);
        MaxBot::factory()->create(['max_user_id' => 55, 'username' => 'taken_bot']);
        $this->actingAs(User::factory()->create());

        $this->postJson('/api/max-bots', ['token' => 'wrong'])->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->postJson('/api/max-bots', ['token' => 'foreign'])->assertUnprocessable()->assertJsonValidationErrors('token');

        $this->assertDatabaseCount('max_bots', 1);
    }

    public function test_owner_sets_default_form_but_not_a_foreign_one_and_strangers_cannot_touch_bot(): void
    {
        [$form, $bot] = $this->formWithBot();
        $foreignForm = Form::factory()->create();

        $this->actingAs($form->user);
        $this->patchJson("/api/max-bots/{$bot->id}", ['defaultFormId' => $foreignForm->id])->assertUnprocessable();
        $this->patchJson("/api/max-bots/{$bot->id}", ['defaultFormId' => $form->id])->assertOk()->assertJsonPath('data.defaultFormId', $form->id);

        $this->actingAs(User::factory()->create());
        $this->patchJson("/api/max-bots/{$bot->id}", ['defaultFormId' => null])->assertForbidden();
        $this->deleteJson("/api/max-bots/{$bot->id}")->assertForbidden();

        $this->actingAs($form->user)->deleteJson("/api/max-bots/{$bot->id}")->assertNoContent();
        $this->assertDatabaseCount('max_bots', 0);
    }

    public function test_bot_button_opens_default_form_only_while_it_is_active(): void
    {
        [$form, $bot] = $this->formWithBot();

        $this->getJson('/api/public/max-bots/romashka_bot')->assertNotFound();

        $bot->update(['default_form_id' => $form->id]);
        $this->getJson('/api/public/max-bots/romashka_bot')->assertOk()->assertExactJson(['defaultFormId' => $form->id]);

        $form->update(['status' => 'archive']);
        $this->getJson('/api/public/max-bots/romashka_bot')->assertNotFound();
        $this->getJson('/api/public/max-bots/unknown_bot')->assertNotFound();
    }

    public function test_form_opened_in_max_is_prefilled_from_verified_profile(): void
    {
        [$form] = $this->formWithBot();

        $this->getJson("/api/public/forms/{$form->id}?maxBot=romashka_bot&visitorId=browser-1", $this->maxHeaders($this->initData()))
            ->assertOk()
            ->assertJsonPath('prefill.firstName', 'Артур')
            ->assertJsonPath('prefill.lastName', 'Хасаханов');
    }

    public function test_form_ignores_launch_data_that_is_invalid_or_signed_by_a_bot_of_another_owner(): void
    {
        [$form] = $this->formWithBot();
        MaxBot::factory()->create(['token' => 'stranger-token', 'username' => 'stranger_bot']);

        $this->getJson("/api/public/forms/{$form->id}?maxBot=romashka_bot", $this->maxHeaders($this->initData(token: 'forged')))
            ->assertOk()->assertJsonPath('prefill', null);

        $this->getJson("/api/public/forms/{$form->id}?maxBot=stranger_bot", $this->maxHeaders($this->initData(token: 'stranger-token')))
            ->assertOk()->assertJsonPath('prefill', null);

        $this->getJson("/api/public/forms/{$form->id}")->assertOk()->assertJsonPath('prefill', null);
    }

    public function test_lead_from_max_keeps_messenger_identity_and_reaches_webhook(): void
    {
        [$form, $bot, $name, $phone] = $this->formWithBot();

        $this->postJson("/api/public/forms/{$form->id}/leads?maxBot=romashka_bot", [
            'visitorId' => 'browser-1',
            'values' => [$name->id => 'Артур', $phone->id => '+79991234567'],
            'privacy' => true,
        ], $this->maxHeaders($this->initData()))->assertCreated();

        $lead = Lead::sole();
        $this->assertSame($bot->id, $lead->max_bot_id);
        $this->assertSame(7827816, $lead->max_user_id);
        $this->assertSame(400925130, $lead->max_chat_id);
        $this->assertSame('Артур Хасаханов', $lead->max_name);
        $this->assertSame('max_7827816', $lead->visitor_id);
        $this->assertSame('max', $lead->source);

        $this->actingAs($form->user)->getJson("/api/forms/{$form->id}/leads")
            ->assertOk()
            ->assertJsonPath('data.0.max.userId', 7827816)
            ->assertJsonPath('data.0.max.chatId', 400925130);

        $payload = WebhookPayload::forLead(WebhookEvent::LeadCompleted, $lead->load('form.blocks'));
        $this->assertSame(['userId' => 7827816, 'chatId' => 400925130, 'name' => 'Артур Хасаханов', 'username' => null], $payload['lead']['max']);
    }

    public function test_lead_without_valid_launch_data_is_saved_as_ordinary_web_lead(): void
    {
        [$form, , $name, $phone] = $this->formWithBot();

        $this->postJson("/api/public/forms/{$form->id}/leads?maxBot=romashka_bot", [
            'visitorId' => 'browser-1',
            'values' => [$name->id => 'Аноним', $phone->id => '+79991234567'],
            'privacy' => true,
        ], $this->maxHeaders($this->initData(token: 'forged')))->assertCreated();

        $lead = Lead::sole();
        $this->assertNull($lead->max_user_id);
        $this->assertSame('browser-1', $lead->visitor_id);
    }

    public function test_submit_once_follows_max_account_across_devices(): void
    {
        [$form, , $name, $phone] = $this->formWithBot(['submit_once' => true]);
        $url = "/api/public/forms/{$form->id}";
        $headers = $this->maxHeaders($this->initData());

        $this->postJson("{$url}/leads?maxBot=romashka_bot", [
            'visitorId' => 'phone-browser', 'values' => [$name->id => 'Артур', $phone->id => '+79991234567'], 'privacy' => true,
        ], $headers)->assertCreated();

        // Тот же человек с другого устройства и с другим телефоном в анкете.
        $this->getJson("{$url}?maxBot=romashka_bot&visitorId=desktop-browser", $headers)->assertJsonPath('alreadySubmitted', true);
        $this->postJson("{$url}/leads?maxBot=romashka_bot", [
            'visitorId' => 'desktop-browser', 'values' => [$name->id => 'Артур', $phone->id => '+79990000001'], 'privacy' => true,
        ], $headers)->assertConflict();

        $this->assertDatabaseCount('leads', 1);
    }

    public function test_person_who_opened_form_in_max_and_typed_nothing_is_kept_as_opened_lead(): void
    {
        [$form, $bot, $name] = $this->formWithBot();
        $url = "/api/public/forms/{$form->id}";
        $headers = $this->maxHeaders($this->initData());

        // Открыл дважды и ничего не ввёл: запись одна.
        $this->postJson("{$url}/views?maxBot=romashka_bot", ['visitorId' => 'browser-1'], $headers)->assertNoContent();
        $this->postJson("{$url}/views?maxBot=romashka_bot", ['visitorId' => 'browser-1'], $headers)->assertNoContent();
        $this->putJson("{$url}/draft?maxBot=romashka_bot", ['visitorId' => 'browser-1', 'values' => []], $headers)->assertNoContent();

        $lead = Lead::sole();
        $this->assertFalse($lead->started);
        $this->assertSame(LeadStatus::Draft, $lead->status);
        $this->assertSame([7827816, 400925130, $bot->id], [$lead->max_user_id, $lead->max_chat_id, $lead->max_bot_id]);

        // Через полчаса бездействия он становится «открыл и ушёл»: виден в своём фильтре, но не среди упущенных.
        $this->travel(config('leadforms.missed_after_minutes') + 1)->minutes();
        $this->artisan('leads:mark-missed')->assertSuccessful();

        $this->actingAs($form->user);
        $this->getJson("/api/forms/{$form->id}/leads?status=missed")->assertJsonCount(0, 'data');
        $this->getJson("/api/forms/{$form->id}/leads?status=opened")
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.started', false)
            ->assertJsonPath('data.0.max.chatId', 400925130)
            ->assertJsonPath('data.0.stoppedAt.blockId', $name->id);
        $this->getJson("/api/forms/{$form->id}/leads")->assertJsonCount(1, 'data');
    }

    public function test_opened_lead_becomes_started_when_the_person_begins_to_type(): void
    {
        [$form, , $name] = $this->formWithBot();
        $url = "/api/public/forms/{$form->id}";
        $headers = $this->maxHeaders($this->initData());

        $this->postJson("{$url}/views?maxBot=romashka_bot", ['visitorId' => 'browser-1'], $headers)->assertNoContent();
        $this->putJson("{$url}/draft?maxBot=romashka_bot", ['visitorId' => 'browser-1', 'values' => [$name->id => 'Артур']], $headers)->assertNoContent();

        $lead = Lead::sole();
        $this->assertTrue($lead->started);
        $this->assertSame('Артур', $lead->name);
    }

    public function test_person_who_left_and_came_back_later_continues_the_same_lead(): void
    {
        [$form, , $name, $phone] = $this->formWithBot();
        $url = "/api/public/forms/{$form->id}";

        $this->postJson("{$url}/views?maxBot=romashka_bot", ['visitorId' => 'browser-1'], $this->maxHeaders($this->initData()))->assertNoContent();
        $this->travel(config('leadforms.missed_after_minutes') + 1)->minutes();
        $this->artisan('leads:mark-missed')->assertSuccessful();
        $this->assertSame(LeadStatus::Missed, Lead::sole()->status);

        $this->postJson("{$url}/leads?maxBot=romashka_bot", [
            'visitorId' => 'browser-1', 'values' => [$name->id => 'Артур', $phone->id => '+79991234567'], 'privacy' => true,
        ], $this->maxHeaders($this->initData()))->assertCreated();

        $lead = Lead::sole();
        $this->assertSame(LeadStatus::Completed, $lead->status);
        $this->assertTrue($lead->started);
        $this->assertNull($lead->missed_at);
    }

    public function test_view_outside_max_creates_no_lead(): void
    {
        [$form] = $this->formWithBot();

        $this->postJson("/api/public/forms/{$form->id}/views", ['visitorId' => 'browser-1'])->assertNoContent();
        $this->postJson("/api/public/forms/{$form->id}/views?maxBot=romashka_bot", ['visitorId' => 'browser-1'], $this->maxHeaders($this->initData(token: 'forged')))
            ->assertNoContent();

        $this->assertDatabaseCount('leads', 0);
        $this->assertDatabaseCount('form_views', 2);
    }

    public function test_member_uses_workspace_bot_connected_by_admin_but_cannot_manage_it(): void
    {
        [$adminForm, $bot] = $this->formWithBot();
        $member = User::factory()->member($adminForm->user->workspace)->create();
        Http::fake(['platform-api2.max.ru/me' => Http::response(['user_id' => 99, 'first_name' => 'Бот', 'username' => 'member_bot', 'is_bot' => true])]);

        $this->actingAs($member);
        $this->getJson('/api/max-bots')
            ->assertOk()
            ->assertJsonPath('canManage', false)
            ->assertJsonPath('data.0.username', 'romashka_bot')
            ->assertJsonPath('forms', []);

        $this->postJson('/api/max-bots', ['token' => 'member-token'])->assertForbidden();
        $this->patchJson("/api/max-bots/{$bot->id}", ['defaultFormId' => null])->assertForbidden();
        $this->deleteJson("/api/max-bots/{$bot->id}")->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_form_of_a_member_opens_in_the_bot_connected_by_admin(): void
    {
        [$adminForm] = $this->formWithBot();
        $member = User::factory()->member($adminForm->user->workspace)->create();
        $form = Form::factory()->for($member)->create();
        $name = FormBlock::factory()->for($form)->ofType(BlockType::InputFirstName)->create(['position' => 1]);
        $phone = FormBlock::factory()->for($form)->ofType(BlockType::InputPhone)->create(['position' => 2]);
        $headers = $this->maxHeaders($this->initData());

        $this->getJson("/api/public/forms/{$form->id}?maxBot=romashka_bot", $headers)->assertOk()->assertJsonPath('prefill.firstName', 'Артур');

        $this->postJson("/api/public/forms/{$form->id}/leads?maxBot=romashka_bot", [
            'visitorId' => 'browser-1', 'values' => [$name->id => 'Артур', $phone->id => '+79991234567'], 'privacy' => true,
        ], $headers)->assertCreated();

        $this->assertSame(7827816, Lead::sole()->max_user_id);
    }

    public function test_admin_can_make_a_form_of_a_member_the_default_one(): void
    {
        [$adminForm, $bot] = $this->formWithBot();
        $memberForm = Form::factory()->for(User::factory()->member($adminForm->user->workspace)->create())->create();

        $this->actingAs($adminForm->user)
            ->patchJson("/api/max-bots/{$bot->id}", ['defaultFormId' => $memberForm->id])
            ->assertOk()
            ->assertJsonPath('data.defaultFormId', $memberForm->id);
    }

    public function test_shared_service_bot_opens_forms_of_any_workspace(): void
    {
        [, $bot] = $this->formWithBot();
        $this->artisan('max:share-bot', ['username' => '@romashka_bot'])->assertSuccessful();
        $this->assertTrue($bot->refresh()->is_shared);

        // Форма совсем другого пространства, своих ботов у него нет.
        $form = Form::factory()->create();
        $name = FormBlock::factory()->for($form)->ofType(BlockType::InputFirstName)->create(['position' => 1]);
        $phone = FormBlock::factory()->for($form)->ofType(BlockType::InputPhone)->create(['position' => 2]);
        $headers = $this->maxHeaders($this->initData());

        $this->getJson("/api/public/forms/{$form->id}?maxBot=romashka_bot", $headers)->assertOk()->assertJsonPath('prefill.firstName', 'Артур');
        $this->postJson("/api/public/forms/{$form->id}/leads?maxBot=romashka_bot", [
            'visitorId' => 'browser-1', 'values' => [$name->id => 'Артур', $phone->id => '+79991234567'], 'privacy' => true,
        ], $headers)->assertCreated();

        $lead = Lead::sole();
        $this->assertSame([7827816, $bot->id, $form->id], [$lead->max_user_id, $lead->max_bot_id, $lead->form_id]);

        // После отзыва бот снова работает только для своего пространства.
        $this->artisan('max:share-bot', ['username' => 'romashka_bot', '--revoke' => true])->assertSuccessful();
        $this->getJson("/api/public/forms/{$form->id}?maxBot=romashka_bot", $headers)->assertOk()->assertJsonPath('prefill', null);
        $this->artisan('max:share-bot', ['username' => 'no_such_bot'])->assertFailed();
    }

    public function test_other_workspaces_see_shared_bot_but_cannot_manage_it_or_see_its_settings(): void
    {
        [$ownerForm, $bot] = $this->formWithBot();
        $bot->forceFill(['is_shared' => true, 'default_form_id' => $ownerForm->id])->save();
        $stranger = User::factory()->create();
        $ownBot = MaxBot::factory()->for($stranger)->create(['name' => 'Свой бот']);

        $response = $this->actingAs($stranger)->getJson('/api/max-bots')->assertOk()->assertJsonCount(2, 'data');

        // Свой бот первым, общий — после него и без настроек владельца.
        $response->assertJsonPath('data.0.id', $ownBot->id)
            ->assertJsonPath('data.0.canManage', true)
            ->assertJsonPath('data.0.shared', false)
            ->assertJsonPath('data.1.id', $bot->id)
            ->assertJsonPath('data.1.shared', true)
            ->assertJsonPath('data.1.canManage', false)
            ->assertJsonMissingPath('data.1.defaultFormId')
            ->assertJsonMissingPath('data.1.miniAppUrl');
        $this->assertStringNotContainsString($ownerForm->id, $response->getContent());

        $this->patchJson("/api/max-bots/{$bot->id}", ['defaultFormId' => null])->assertForbidden();
        $this->deleteJson("/api/max-bots/{$bot->id}")->assertForbidden();

        // Владелец по-прежнему управляет своим ботом.
        $this->actingAs($ownerForm->user)->getJson('/api/max-bots')
            ->assertJsonPath('data.0.canManage', true)
            ->assertJsonPath('data.0.defaultFormId', $ownerForm->id);
    }

    public function test_bot_cannot_be_made_shared_through_the_api(): void
    {
        [$form, $bot] = $this->formWithBot();

        $this->actingAs($form->user)->patchJson("/api/max-bots/{$bot->id}", ['defaultFormId' => null, 'is_shared' => true, 'shared' => true])->assertOk();

        $this->assertFalse($bot->refresh()->is_shared);
    }

    public function test_returning_max_user_gets_phone_from_earlier_lead_in_the_same_workspace(): void
    {
        [$form] = $this->formWithBot();
        $headers = $this->maxHeaders($this->initData());
        $url = "/api/public/forms/{$form->id}?maxBot=romashka_bot";

        // Первый визит: номера ещё нет.
        $this->getJson($url, $headers)->assertOk()->assertJsonPath('prefill.phone', null);

        // Человек оставлял номер в другой форме того же пространства (даже не отправив её).
        $other = Form::factory()->for($form->user)->create();
        Lead::factory()->for($other)->draft()->create(['social_network' => 'max', 'max_user_id' => 7827816, 'phone' => '+79990000001', 'updated_at' => now()->subDay()]);
        Lead::factory()->for($other)->create(['social_network' => 'max', 'max_user_id' => 7827816, 'phone' => '+79991234567']);
        // Чужие заявки не подходят: другой пользователь MAX и заявка без аккаунта MAX.
        Lead::factory()->for($form)->create(['social_network' => 'max', 'max_user_id' => 111, 'phone' => '+70000000111']);
        Lead::factory()->for($form)->create(['max_user_id' => null, 'phone' => '+70000000222']);

        $this->getJson($url, $headers)->assertOk()->assertJsonPath('prefill.phone', '+79991234567');

        // Без подтверждённого запуска из MAX номер не отдаётся.
        $this->getJson("/api/public/forms/{$form->id}")->assertJsonPath('prefill', null);
        $this->getJson($url, $this->maxHeaders($this->initData(token: 'forged')))->assertJsonPath('prefill', null);
    }

    public function test_phone_is_not_shared_between_workspaces_through_the_shared_bot(): void
    {
        [$ownerForm, $bot] = $this->formWithBot();
        $bot->forceFill(['is_shared' => true])->save();
        Lead::factory()->for($ownerForm)->create(['social_network' => 'max', 'max_user_id' => 7827816, 'phone' => '+79991234567']);

        // Форма другого пространства открыта тем же человеком в общем боте.
        $strangerForm = Form::factory()->create();

        $this->getJson("/api/public/forms/{$strangerForm->id}?maxBot=romashka_bot", $this->maxHeaders($this->initData()))
            ->assertOk()
            ->assertJsonPath('prefill.firstName', 'Артур')
            ->assertJsonPath('prefill.phone', null);
    }

    public function test_browser_cannot_claim_visitor_id_reserved_for_max_accounts(): void
    {
        [$form, , $name, $phone] = $this->formWithBot();

        $this->postJson("/api/public/forms/{$form->id}/leads", [
            'visitorId' => 'max_7827816', 'values' => [$name->id => 'Чужой', $phone->id => '+79991234567'], 'privacy' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('visitorId');
    }
}
