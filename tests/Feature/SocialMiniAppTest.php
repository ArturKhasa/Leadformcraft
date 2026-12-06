<?php

namespace Tests\Feature;

use App\Enums\BlockType;
use App\Enums\SocialNetwork;
use App\Enums\WebhookEvent;
use App\Models\Form;
use App\Models\FormBlock;
use App\Models\Lead;
use App\Models\MaxBot;
use App\Models\User;
use App\Support\Social\LaunchResolver;
use App\Support\Social\VkLaunchParams;
use App\Support\WebhookPayload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SocialMiniAppTest extends TestCase
{
    use RefreshDatabase;

    private const string VK_SECRET = 'vk-protected-key';

    private const string TELEGRAM_TOKEN = '7000000001:AAF-test-telegram-token-0123456789abc';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.vk.app_id' => '53000001', 'services.vk.ok_app_id' => '512000000001', 'services.vk.secret' => self::VK_SECRET]);
    }

    /**
     * Строка запроса, с которой VK открывает мини-приложение: подпись считается по параметрам vk_*.
     *
     * @param  array<string, string>  $overrides
     */
    private function vkQuery(array $overrides = [], string $secret = self::VK_SECRET): string
    {
        $params = [
            'vk_access_token_settings' => '',
            'vk_app_id' => '53000001',
            'vk_are_notifications_enabled' => '0',
            'vk_language' => 'ru',
            'vk_platform' => 'mobile_android',
            'vk_ref' => 'other',
            'vk_ts' => (string) now()->timestamp,
            'vk_user_id' => '133329760',
            ...$overrides,
        ];

        ksort($params, SORT_STRING);
        $sign = rtrim(strtr(base64_encode(hash_hmac('sha256', http_build_query($params), $secret, true)), '+/', '-_'), '=');

        // Параметры без префикса vk_ в подпись не входят.
        return http_build_query([...$params, 'sign' => $sign, 'odr_enabled' => '1']);
    }

    /**
     * Данные запуска Telegram: подписаны так же, как в MAX, но без чата.
     */
    private function telegramInitData(string $token = self::TELEGRAM_TOKEN): string
    {
        $params = [
            'auth_date' => (string) now()->timestamp,
            'query_id' => 'AAHdF6IQAAAAAN0XohDhrOrc',
            'signature' => 'third-party-signature',
            'user' => json_encode(['id' => 279058397, 'first_name' => 'Анна', 'last_name' => 'Ким', 'username' => 'anna_kim'], JSON_UNESCAPED_UNICODE),
        ];

        ksort($params, SORT_STRING);
        $checkString = implode("\n", array_map(fn ($key, $value) => "{$key}={$value}", array_keys($params), $params));
        $hash = hash_hmac('sha256', $checkString, hash_hmac('sha256', $token, 'WebAppData', true));

        return collect([...$params, 'hash' => $hash])->map(fn ($value, $key) => $key.'='.rawurlencode($value))->implode('&');
    }

    /**
     * @return array{0: Form, 1: FormBlock}
     */
    private function formWithPhone(): array
    {
        $form = Form::factory()->create(['privacy_enabled' => false]);

        return [$form, FormBlock::factory()->for($form)->ofType(BlockType::InputPhone)->create()];
    }

    public function test_vk_launch_params_are_verified_as_documented_by_vk(): void
    {
        $apps = ['53000001', '512000000001'];

        $launch = VkLaunchParams::verify('?'.$this->vkQuery(), self::VK_SECRET, $apps, 3600);
        $this->assertSame(SocialNetwork::Vk, $launch?->network);
        $this->assertSame(133329760, $launch->userId);
        $this->assertSame('vk_133329760', $launch->visitorId());

        $inOk = VkLaunchParams::verify($this->vkQuery(['vk_client' => 'ok', 'vk_app_id' => '512000000001']), self::VK_SECRET, $apps, 3600);
        $this->assertSame(SocialNetwork::Ok, $inOk?->network);
        $this->assertSame('ok_133329760', $inOk->visitorId());

        $valid = $this->vkQuery();
        $this->assertNull(VkLaunchParams::verify(str_replace('133329760', '1', $valid), self::VK_SECRET, $apps, 3600), 'изменённые данные');
        $this->assertNull(VkLaunchParams::verify($this->vkQuery(secret: 'another-key'), self::VK_SECRET, $apps, 3600), 'чужой ключ');
        $this->assertNull(VkLaunchParams::verify($this->vkQuery(['vk_app_id' => '777']), self::VK_SECRET, $apps, 3600), 'чужое приложение');
        $this->assertNull(VkLaunchParams::verify($this->vkQuery(['vk_ts' => (string) now()->subHours(2)->timestamp]), self::VK_SECRET, $apps, 3600), 'устаревшие данные');
        $this->assertNull(VkLaunchParams::verify('sign=abc', self::VK_SECRET, $apps, 3600), 'нет параметров');
        $this->assertNull(VkLaunchParams::verify($valid, '', $apps, 3600), 'ключ не задан');
    }

    public function test_lead_from_vk_keeps_profile_and_reaches_webhook(): void
    {
        [$form, $phone] = $this->formWithPhone();
        $headers = [LaunchResolver::VK_HEADER => $this->vkQuery()];

        $this->postJson("/api/public/forms/{$form->id}/views", ['visitorId' => 'browser-1'], $headers)->assertNoContent();
        $this->postJson("/api/public/forms/{$form->id}/leads", [
            'visitorId' => 'browser-1', 'values' => [$phone->id => '+79991234567'], 'meta' => ['utm' => ['source' => 'vk_ads']],
        ], $headers)->assertCreated();

        // Тот, кто открыл форму и потом отправил её, остаётся одной заявкой.
        $lead = Lead::sole();
        $this->assertSame(SocialNetwork::Vk, $lead->social_network);
        $this->assertSame('vk_133329760', $lead->visitor_id);
        $this->assertSame('vk', $lead->source);
        $this->assertNull($lead->max_bot_id);

        $social = ['network' => 'vk', 'userId' => 133329760, 'chatId' => null, 'name' => null, 'username' => null, 'profileUrl' => 'https://vk.com/id133329760'];
        $this->actingAs($form->user)->getJson("/api/forms/{$form->id}/leads")
            ->assertOk()
            ->assertJsonPath('data.0.social', $social)
            ->assertJsonPath('data.0.max', null);

        $payload = WebhookPayload::forLead(WebhookEvent::LeadCompleted, $lead->load('form.blocks'));
        $this->assertSame($social, $payload['lead']['social']);
        $this->assertNull($payload['lead']['max']);
    }

    public function test_lead_from_ok_is_told_apart_from_vk_and_forged_launch_is_an_ordinary_web_lead(): void
    {
        [$form, $phone] = $this->formWithPhone();
        $body = ['visitorId' => 'browser-1', 'values' => [$phone->id => '+79991234567']];

        $this->postJson("/api/public/forms/{$form->id}/leads", $body, [
            LaunchResolver::VK_HEADER => $this->vkQuery(['vk_client' => 'ok', 'vk_app_id' => '512000000001']),
        ])->assertCreated();
        $this->postJson("/api/public/forms/{$form->id}/leads", $body, [LaunchResolver::VK_HEADER => $this->vkQuery(secret: 'forged')])->assertCreated();

        [$fromOk, $forged] = Lead::query()->orderBy('created_at')->orderBy('id')->get()->sortBy(fn (Lead $lead) => $lead->social_network === null)->values();
        $this->assertSame('ok_133329760', $fromOk->visitor_id);
        $this->assertSame('https://ok.ru/profile/133329760', $fromOk->socialProfile()['profileUrl']);
        $this->assertNull($forged->social_network);
        $this->assertSame('browser-1', $forged->visitor_id);
    }

    public function test_vk_launch_is_ignored_until_service_sets_the_app_key(): void
    {
        config(['services.vk.secret' => null]);
        [$form] = $this->formWithPhone();

        $this->postJson("/api/public/forms/{$form->id}/views", ['visitorId' => 'browser-1'], [LaunchResolver::VK_HEADER => $this->vkQuery()])->assertNoContent();

        $this->assertDatabaseEmpty('leads');
        $this->actingAs($form->user)->getJson('/api/max-bots')->assertJsonPath('vk', ['appId' => null, 'okAppId' => null]);
    }

    public function test_admin_connects_telegram_bot_and_it_does_not_clash_with_a_max_bot_of_the_same_name(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => [
            'id' => 7000000001, 'is_bot' => true, 'first_name' => 'Ромашка', 'username' => 'romashka_bot',
        ]])]);
        $admin = User::factory()->create();
        MaxBot::factory()->for($admin)->create(['max_user_id' => 7000000001, 'username' => 'romashka_bot']);

        $this->actingAs($admin)->postJson('/api/max-bots', ['token' => self::TELEGRAM_TOKEN, 'platform' => 'telegram'])
            ->assertCreated()
            ->assertJsonPath('data.platform', 'telegram')
            ->assertJsonPath('data.link', 'https://t.me/romashka_bot')
            ->assertJsonPath('data.miniAppUrl', url('/tg/romashka_bot'))
            ->assertJsonMissingPath('data.token');

        $this->assertSame(2, MaxBot::query()->where('username', 'romashka_bot')->count());
        $this->getJson('/api/max-bots')->assertJsonPath('vk', ['appId' => '53000001', 'okAppId' => '512000000001']);

        // Токен не того вида не уходит в адрес запроса к Telegram.
        Http::fake();
        $this->postJson('/api/max-bots', ['token' => '../getUpdates', 'platform' => 'telegram'])->assertUnprocessable()->assertJsonValidationErrors('token');
        Http::assertNothingSent();
    }

    public function test_telegram_bot_is_connected_by_its_username_when_server_cannot_reach_telegram(): void
    {
        Http::fake(['api.telegram.org/*' => Http::failedConnection()]);
        $admin = User::factory()->create();

        $this->actingAs($admin)->postJson('/api/max-bots', ['token' => self::TELEGRAM_TOKEN, 'platform' => 'telegram'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('username');
        $this->assertDatabaseEmpty('max_bots');

        $this->postJson('/api/max-bots', ['token' => self::TELEGRAM_TOKEN, 'platform' => 'telegram', 'username' => '@romashka_bot'])
            ->assertCreated()
            ->assertJsonPath('data.username', 'romashka_bot')
            ->assertJsonPath('data.miniAppUrl', url('/tg/romashka_bot'));

        // Id бота взят из токена: повторное подключение обновляет ту же запись.
        $this->assertSame(7000000001, MaxBot::sole()->max_user_id);
        $this->postJson('/api/max-bots', ['token' => 'not-a-token', 'platform' => 'telegram', 'username' => 'romashka_bot'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('token');
    }

    public function test_lead_from_telegram_is_checked_against_the_telegram_bot_token(): void
    {
        [$form, $phone] = $this->formWithPhone();
        $bot = MaxBot::factory()->for($form->user)->create(['platform' => 'telegram', 'username' => 'romashka_bot', 'token' => self::TELEGRAM_TOKEN, 'default_form_id' => $form->id]);
        // Бот MAX с тем же ником и другим токеном проверке не мешает и сам такие данные не принимает.
        MaxBot::factory()->for($form->user)->create(['username' => 'romashka_bot', 'token' => 'max-token']);
        $headers = [LaunchResolver::TELEGRAM_HEADER => $this->telegramInitData()];

        $this->getJson("/api/public/forms/{$form->id}?tgBot=romashka_bot", $headers)
            ->assertOk()
            ->assertJsonPath('prefill.firstName', 'Анна');
        $this->getJson("/api/public/forms/{$form->id}?maxBot=romashka_bot", [LaunchResolver::MAX_HEADER => $this->telegramInitData()])
            ->assertOk()
            ->assertJsonPath('prefill', null);

        $this->postJson("/api/public/forms/{$form->id}/leads?tgBot=romashka_bot", ['visitorId' => 'browser-1', 'values' => [$phone->id => '+79991234567']], $headers)
            ->assertCreated();

        $lead = Lead::sole();
        $this->assertSame('tg_279058397', $lead->visitor_id);
        $this->assertSame($bot->id, $lead->max_bot_id);
        $this->assertSame('telegram', $lead->source);
        $this->assertSame(
            ['network' => 'telegram', 'userId' => 279058397, 'chatId' => null, 'name' => 'Анна Ким', 'username' => 'anna_kim', 'profileUrl' => 'https://t.me/anna_kim'],
            $lead->socialProfile(),
        );

        $this->getJson('/api/public/bots/telegram/romashka_bot')->assertOk()->assertExactJson(['defaultFormId' => $form->id]);
        $this->getJson('/api/public/bots/max/romashka_bot')->assertNotFound();
    }

    public function test_browser_cannot_claim_visitor_id_reserved_for_social_accounts(): void
    {
        [$form, $phone] = $this->formWithPhone();

        foreach (['vk_1', 'ok_1', 'tg_1', 'MAX_1'] as $visitorId) {
            $this->postJson("/api/public/forms/{$form->id}/leads", ['visitorId' => $visitorId, 'values' => [$phone->id => '+79991234567']])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('visitorId');
        }
    }
}
