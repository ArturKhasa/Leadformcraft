<?php

namespace Tests\Feature;

use App\Enums\SocialNetwork;
use App\Models\MaxBot;
use App\Models\SupportChannel;
use App\Models\SupportChat;
use App\Models\SupportRelay;
use App\Models\User;
use App\Support\SupportDesk\SupportDesk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SupportDeskTest extends TestCase
{
    use RefreshDatabase;

    private const string TOKEN = '7000000001:AAF-test-telegram-token-0123456789abc';

    private const int OPERATORS = -1002000000001;

    private const int CLIENT = 279058397;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    private function telegramChannel(array $attributes = []): SupportChannel
    {
        $bot = MaxBot::factory()->create(['platform' => SocialNetwork::Telegram, 'username' => 'lfc_support_bot', 'token' => self::TOKEN]);

        return SupportChannel::factory()->for($bot, 'bot')->create(['operator_chat_id' => self::OPERATORS, ...$attributes]);
    }

    private function maxChannel(): SupportChannel
    {
        $bot = MaxBot::factory()->create(['username' => 'lfc_support_bot', 'token' => 'max-token']);

        return SupportChannel::factory()->for($bot, 'bot')->create(['operator_chat_id' => self::OPERATORS]);
    }

    /**
     * Человек, который уже открыл бота по кнопке «Поддержка» из кабинета.
     */
    private function cabinetClient(SupportChannel $channel, int $messengerUserId = self::CLIENT, ?User $user = null): SupportChat
    {
        return SupportChat::factory()->for($channel, 'channel')->for($user ?? User::factory()->create())->create([
            'chat_id' => $messengerUserId,
            'messenger_user_id' => $messengerUserId,
        ]);
    }

    /**
     * Сообщение Telegram так, как его присылает вебхук.
     *
     * @param  array<string, mixed>  $message
     */
    private function telegramUpdate(SupportChannel $channel, array $message, ?string $secret = null): TestResponse
    {
        return $this->postJson("/api/public/support/{$channel->id}", ['update_id' => 1, 'message' => [
            'message_id' => 10,
            'from' => ['id' => self::CLIENT, 'is_bot' => false, 'first_name' => 'Анна', 'last_name' => 'Ким', 'username' => 'anna_kim'],
            'chat' => ['id' => self::CLIENT, 'type' => 'private'],
            ...$message,
        ]], ['X-Telegram-Bot-Api-Secret-Token' => $secret ?? $channel->webhook_secret]);
    }

    private function fakeTelegram(string $method, int $messageId = 500): void
    {
        Http::fake(['api.telegram.org/bot'.self::TOKEN.'/'.$method => Http::response(['ok' => true, 'result' => ['message_id' => $messageId]])]);
    }

    public function test_webhook_with_wrong_secret_returns_403_and_relays_nothing(): void
    {
        $channel = $this->telegramChannel();

        $this->telegramUpdate($channel, ['text' => 'Здравствуйте'], 'guessed-secret')->assertForbidden();
        $this->postJson("/api/public/support/{$channel->id}", [])->assertForbidden();

        Http::assertNothingSent();
        $this->assertSame(0, SupportChat::count());
    }

    public function test_message_from_cabinet_user_is_relayed_to_operators_with_author_and_account(): void
    {
        $channel = $this->telegramChannel();
        $this->cabinetClient($channel, user: User::factory()->create(['email' => 'anna@example.com']));
        $this->fakeTelegram('sendMessage');

        $this->telegramUpdate($channel, ['text' => 'Не приходят заявки'])->assertOk();

        Http::assertSent(fn (Request $request) => $request['chat_id'] === self::OPERATORS
            && str_starts_with($request['text'], "От: Анна Ким (@anna_kim)\nАккаунт: anna@example.com")
            && str_ends_with($request['text'], "\n\nНе приходят заявки"));
        $this->assertSame('500', SupportChat::sole()->relays()->sole()->operator_message_id);
    }

    public function test_person_who_did_not_come_from_the_cabinet_is_ignored(): void
    {
        $channel = $this->telegramChannel();

        $this->telegramUpdate($channel, ['text' => '/start'])->assertOk();
        $this->telegramUpdate($channel, ['text' => 'заполнить анкету'])->assertOk();

        Http::assertNothingSent();
        $this->assertSame(0, SupportChat::count());
    }

    public function test_start_from_cabinet_link_attaches_account_and_operators_see_it(): void
    {
        $channel = $this->telegramChannel();
        $user = User::factory()->create(['email' => 'anna@example.com']);
        $user->workspace->update(['name' => 'Ромашка']);
        $payload = str($this->app->make(SupportDesk::class)->link($channel, $user))->after('?start=');
        $this->fakeTelegram('sendMessage');

        $this->telegramUpdate($channel, ['text' => "/start {$payload}"])->assertOk();

        Http::assertSent(fn (Request $request) => $request['chat_id'] === self::CLIENT && str_contains($request['text'], 'Это поддержка'));
        $this->assertTrue(SupportChat::sole()->user->is($user));
        $this->assertSame(0, SupportRelay::count(), 'команда запуска операторам не пересылается');

        $this->telegramUpdate($channel, ['text' => 'Вопрос по тарифу'])->assertOk();

        Http::assertSent(fn (Request $request) => str_contains($request['text'], 'Аккаунт: anna@example.com, пространство «Ромашка»'));
    }

    public function test_start_with_forged_payload_does_not_attach_account(): void
    {
        $channel = $this->telegramChannel();
        $user = User::factory()->create();

        $this->telegramUpdate($channel, ['text' => "/start u{$user->id}-".str_repeat('a', 32)])->assertOk();
        $this->telegramUpdate($channel, ['text' => 'Смените мне почту'])->assertOk();

        Http::assertNothingSent();
        $this->assertSame(0, SupportChat::count());
    }

    public function test_operator_reply_is_copied_to_the_person_who_wrote(): void
    {
        $channel = $this->telegramChannel();
        $chat = SupportChat::factory()->for($channel, 'channel')->create(['chat_id' => self::CLIENT, 'messenger_user_id' => self::CLIENT]);
        $chat->relays()->create(['operator_message_id' => '500']);
        $this->fakeTelegram('copyMessage');

        $this->telegramUpdate($channel, [
            'message_id' => 77,
            'from' => ['id' => 42, 'is_bot' => false, 'first_name' => 'Оператор'],
            'chat' => ['id' => self::OPERATORS, 'type' => 'supergroup'],
            'text' => 'Проверьте адрес интеграции',
            'reply_to_message' => ['message_id' => 500],
        ])->assertOk();

        Http::assertSent(fn (Request $request) => $request['chat_id'] === self::CLIENT
            && $request['from_chat_id'] === self::OPERATORS
            && $request['message_id'] === 77);
        $this->assertSame(1, SupportChat::count(), 'оператор не становится обратившимся');
    }

    public function test_operators_are_told_when_reply_cannot_be_delivered(): void
    {
        $channel = $this->telegramChannel();
        $chat = SupportChat::factory()->for($channel, 'channel')->create(['name' => 'Анна Ким']);
        $chat->relays()->create(['operator_message_id' => '500']);
        Http::fake([
            'api.telegram.org/bot'.self::TOKEN.'/copyMessage' => Http::response(['ok' => false, 'description' => 'Forbidden: bot was blocked by the user'], 403),
            'api.telegram.org/bot'.self::TOKEN.'/sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 501]]),
        ]);

        $this->telegramUpdate($channel, [
            'chat' => ['id' => self::OPERATORS, 'type' => 'supergroup'],
            'text' => 'Ответ',
            'reply_to_message' => ['message_id' => 500],
        ])->assertOk();

        Http::assertSent(fn (Request $request) => $request['chat_id'] === self::OPERATORS && str_starts_with($request['text'] ?? '', 'Ответ не доставлен: Анна Ким'));
    }

    public function test_messages_outside_private_dialog_and_operator_chatter_are_ignored(): void
    {
        $channel = $this->telegramChannel();

        $this->telegramUpdate($channel, ['chat' => ['id' => -100555, 'type' => 'group'], 'text' => 'Привет всем'])->assertOk();
        $this->telegramUpdate($channel, ['chat' => ['id' => self::OPERATORS, 'type' => 'supergroup'], 'text' => 'Кто возьмёт?'])->assertOk();
        $this->telegramUpdate($channel, [
            'chat' => ['id' => self::OPERATORS, 'type' => 'supergroup'],
            'text' => 'Ответ не на обращение',
            'reply_to_message' => ['message_id' => 999],
        ])->assertOk();

        Http::assertNothingSent();
        $this->assertSame(0, SupportChat::count());
    }

    public function test_operators_chat_is_bound_only_by_the_issued_code(): void
    {
        $channel = SupportChannel::factory()
            ->for(MaxBot::factory()->create(['platform' => SocialNetwork::Telegram, 'token' => self::TOKEN]), 'bot')
            ->awaitingOperators('AB12CD34')
            ->create();
        $group = ['chat' => ['id' => self::OPERATORS, 'type' => 'supergroup']];

        $this->telegramUpdate($channel, [...$group, 'text' => '/operators WRONG000'])->assertOk();
        $this->telegramUpdate($channel, ['text' => 'Вопрос до привязки чата'])->assertOk();

        Http::assertNothingSent();
        $this->assertNull($channel->refresh()->operator_chat_id);

        $this->fakeTelegram('sendMessage');
        $this->telegramUpdate($channel, [...$group, 'text' => '/operators@lfc_support_bot AB12CD34'])->assertOk();

        $channel->refresh();
        $this->assertSame(self::OPERATORS, $channel->operator_chat_id);
        $this->assertNull($channel->link_code, 'код одноразовый');
    }

    public function test_messenger_outage_returns_500_so_the_update_is_redelivered(): void
    {
        $channel = $this->telegramChannel();
        $this->cabinetClient($channel);
        Http::fake(['api.telegram.org/bot'.self::TOKEN.'/sendMessage' => Http::response(status: 502)]);

        $this->telegramUpdate($channel, ['text' => 'Здравствуйте'])->assertServerError();

        $this->assertSame(0, SupportRelay::count());
    }

    public function test_telegram_requests_go_through_the_configured_proxy(): void
    {
        config(['services.telegram.proxy' => 'http://user:secret@proxy.example.com:8000']);
        $channel = $this->telegramChannel();
        $this->cabinetClient($channel);
        $proxies = [];
        Http::fake(['api.telegram.org/bot'.self::TOKEN.'/sendMessage' => function (Request $request, array $options) use (&$proxies) {
            $proxies[] = $options['proxy'] ?? null;

            return Http::response(['ok' => true, 'result' => ['message_id' => 500]]);
        }]);

        $this->telegramUpdate($channel, ['text' => 'Здравствуйте'])->assertOk();

        $this->assertSame(['http://user:secret@proxy.example.com:8000'], $proxies);
    }

    public function test_max_message_with_attachment_is_forwarded_and_text_reply_is_sent_back(): void
    {
        $channel = $this->maxChannel();
        $this->cabinetClient($channel, 7827816);
        Http::fake(['platform-api2.max.ru/messages*' => Http::response(['message' => ['body' => ['mid' => 'mid.operators.1']]])]);
        $headers = ['X-Max-Bot-Api-Secret' => $channel->webhook_secret];

        $this->postJson("/api/public/support/{$channel->id}", ['update_type' => 'message_created', 'timestamp' => 1, 'message' => [
            'sender' => ['user_id' => 7827816, 'first_name' => 'Иван', 'last_name' => 'Петров', 'is_bot' => false],
            'recipient' => ['chat_id' => 900100, 'chat_type' => 'dialog', 'user_id' => 55],
            'body' => ['mid' => 'mid.client.1', 'seq' => 1, 'text' => 'Скриншот', 'attachments' => [['type' => 'image', 'payload' => ['token' => 't']]]],
        ]], $headers)->assertOk();

        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'max-token')
            && str_contains($request->url(), 'chat_id='.self::OPERATORS)
            && $request['link'] === ['type' => 'forward', 'mid' => 'mid.client.1']
            && str_starts_with($request['text'], 'От: Иван Петров'));
        $this->assertSame('mid.operators.1', SupportRelay::sole()->operator_message_id);

        $this->postJson("/api/public/support/{$channel->id}", ['update_type' => 'message_created', 'timestamp' => 2, 'message' => [
            'sender' => ['user_id' => 42, 'first_name' => 'Оператор', 'is_bot' => false],
            'recipient' => ['chat_id' => self::OPERATORS, 'chat_type' => 'chat'],
            'body' => ['mid' => 'mid.operators.2', 'seq' => 2, 'text' => 'Спасибо, смотрим'],
            'link' => ['type' => 'reply', 'message' => ['mid' => 'mid.operators.1', 'seq' => 1, 'text' => '']],
        ]], $headers)->assertOk();

        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'chat_id=900100') && $request['text'] === 'Спасибо, смотрим');
    }

    public function test_max_bot_start_with_cabinet_payload_attaches_account(): void
    {
        $channel = $this->maxChannel();
        $user = User::factory()->create();
        $payload = (string) str($this->app->make(SupportDesk::class)->link($channel, $user))->after('?start=');
        Http::fake(['platform-api2.max.ru/messages*' => Http::response(['message' => ['body' => ['mid' => 'mid.1']]])]);

        $this->postJson("/api/public/support/{$channel->id}", [
            'update_type' => 'bot_started', 'timestamp' => 1, 'chat_id' => 900100,
            'user' => ['user_id' => 7827816, 'name' => 'Иван'], 'payload' => $payload,
        ], ['X-Max-Bot-Api-Secret' => $channel->webhook_secret])->assertOk();

        $chat = SupportChat::sole();
        $this->assertTrue($chat->user->is($user));
        $this->assertSame($user->workspace_id, $chat->workspace_id);
        $this->assertSame('Иван', $chat->name);
    }

    public function test_cabinet_lists_only_channels_with_operators_and_requires_login(): void
    {
        $this->getJson('/api/support')->assertUnauthorized();

        $channel = $this->telegramChannel();
        SupportChannel::factory()->awaitingOperators()->create();
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson('/api/support')->assertOk()->assertJsonCount(1, 'channels');

        $response->assertJsonPath('channels.0.platform', 'telegram');
        $this->assertMatchesRegularExpression('~^https://t\.me/lfc_support_bot\?start=u'.$user->id.'-[a-f0-9]{32}$~', $response->json('channels.0.link'));
        $this->assertStringNotContainsString($channel->webhook_secret, $response->getContent());
    }

    public function test_command_turns_off_telegram_webhook_and_issues_code_for_operators_chat(): void
    {
        MaxBot::factory()->create(['platform' => SocialNetwork::Telegram, 'username' => 'lfc_support_bot', 'token' => self::TOKEN]);
        Http::fake(['api.telegram.org/bot'.self::TOKEN.'/deleteWebhook' => Http::response(['ok' => true, 'result' => true])]);

        $this->artisan('support:connect-bot', ['username' => '@lfc_support_bot', '--platform' => 'telegram'])->assertSuccessful();

        $channel = SupportChannel::sole();
        $this->assertNull($channel->operator_chat_id);
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{8}$/', $channel->link_code);
        Http::assertSentCount(1);
    }

    public function test_command_subscribes_max_bot_to_the_webhook_address(): void
    {
        MaxBot::factory()->create(['username' => 'lfc_support_bot', 'token' => 'max-token']);
        Http::fake(['platform-api2.max.ru/subscriptions' => Http::response(['success' => true])]);

        $this->artisan('support:connect-bot', ['username' => 'lfc_support_bot'])->assertSuccessful();

        $channel = SupportChannel::sole();
        Http::assertSent(fn (Request $request) => $request['url'] === url("/api/public/support/{$channel->id}")
            && $request['secret'] === $channel->webhook_secret
            && $request['update_types'] === ['message_created', 'bot_started']);
    }

    public function test_poller_relays_fetched_telegram_messages_and_remembers_where_it_stopped(): void
    {
        $channel = $this->telegramChannel();
        $this->cabinetClient($channel);
        $update = fn (int $id, string $text): array => ['update_id' => $id, 'message' => [
            'message_id' => $id,
            'from' => ['id' => self::CLIENT, 'first_name' => 'Анна'],
            'chat' => ['id' => self::CLIENT, 'type' => 'private'],
            'text' => $text,
        ]];
        Http::fake([
            'api.telegram.org/bot'.self::TOKEN.'/getUpdates' => Http::sequence()
                ->push(['ok' => true, 'result' => [$update(840, 'Первый вопрос'), $update(841, 'Второй вопрос')]])
                ->push(['ok' => true, 'result' => []]),
            'api.telegram.org/bot'.self::TOKEN.'/sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 500]]),
        ]);

        $this->artisan('support:poll-telegram', ['--once' => true])->assertSuccessful();

        $this->assertSame(842, $channel->refresh()->update_offset);
        $this->assertSame(2, SupportRelay::count());
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/sendMessage') && str_ends_with($request['text'], 'Второй вопрос'));

        $this->artisan('support:poll-telegram', ['--once' => true])->assertSuccessful();

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/getUpdates') && ($request['offset'] ?? null) === 842);
    }

    public function test_poller_keeps_the_update_for_the_next_run_when_telegram_fails_midway(): void
    {
        Sleep::fake();
        $channel = $this->telegramChannel();
        $this->cabinetClient($channel);
        Http::fake([
            'api.telegram.org/bot'.self::TOKEN.'/getUpdates' => Http::response(['ok' => true, 'result' => [['update_id' => 840, 'message' => [
                'message_id' => 1, 'from' => ['id' => self::CLIENT, 'first_name' => 'Анна'], 'chat' => ['id' => self::CLIENT, 'type' => 'private'], 'text' => 'Вопрос',
            ]]]]),
            'api.telegram.org/bot'.self::TOKEN.'/sendMessage' => Http::response(status: 502),
        ]);

        $this->artisan('support:poll-telegram', ['--once' => true])->assertSuccessful();

        $this->assertNull($channel->refresh()->update_offset);
        $this->assertSame(0, SupportRelay::count());
    }

    public function test_poller_turns_webhook_off_when_telegram_refuses_to_give_updates(): void
    {
        Sleep::fake();
        $this->telegramChannel();
        Http::fake([
            'api.telegram.org/bot'.self::TOKEN.'/getUpdates' => Http::response(['ok' => false, 'description' => 'Conflict: can\'t use getUpdates method while webhook is active'], 409),
            'api.telegram.org/bot'.self::TOKEN.'/deleteWebhook' => Http::response(['ok' => true, 'result' => true]),
        ]);

        $this->artisan('support:poll-telegram', ['--once' => true])->assertSuccessful();

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/deleteWebhook'));
    }

    public function test_command_fails_for_unknown_bot_or_when_messenger_rejects_the_address(): void
    {
        $this->artisan('support:connect-bot', ['username' => 'nobody_bot'])->assertFailed();

        MaxBot::factory()->create(['username' => 'lfc_support_bot', 'token' => 'max-token']);
        Http::fake(['platform-api2.max.ru/subscriptions' => Http::response(['success' => false, 'message' => 'Invalid url'])]);

        $this->artisan('support:connect-bot', ['username' => 'lfc_support_bot'])->assertFailed();
    }
}
