<?php

namespace App\Support\SupportDesk;

use App\Enums\SocialNetwork;
use App\Models\MaxBot;
use App\Models\SupportChannel;
use App\Models\SupportChat;
use App\Models\SupportRelay;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;

/**
 * Поддержка сервиса в мессенджерах: сообщения пользователей кабинета бот передаёт в чат операторов,
 * а ответ оператора на такое сообщение — обратно человеку.
 */
final class SupportDesk
{
    public function __construct(private readonly TelegramMessenger $telegram, private readonly MaxMessenger $max) {}

    public function messenger(MaxBot $bot): Messenger
    {
        return $bot->platform === SocialNetwork::Telegram ? $this->telegram : $this->max;
    }

    /**
     * Ссылка на бота поддержки для пользователя кабинета: по ней оператор увидит, из какого аккаунта пишут.
     */
    public function link(SupportChannel $channel, User $user): string
    {
        return "{$channel->bot->link()}?start=u{$user->id}-{$this->signature($user->id)}";
    }

    /**
     * Обрабатывает сообщение, пришедшее боту поддержки.
     *
     * @throws ConnectionException|RequestException если мессенджер недоступен: он пришлёт сообщение ещё раз
     */
    public function handle(SupportChannel $channel, IncomingMessage $message): void
    {
        $messenger = $this->messenger($channel->bot);
        $token = $channel->bot->token;
        $code = $message->operatorsCode();

        if ($code !== null && $channel->link_code !== null && hash_equals($channel->link_code, $code)) {
            $channel->update(['operator_chat_id' => $message->chatId, 'link_code' => null]);
            $messenger->send($token, $message->chatId, 'Этот чат принимает обращения в поддержку. Чтобы ответить человеку, отправьте ответ (reply) на его сообщение.');

            return;
        }

        if ($channel->operator_chat_id === null) {
            return;
        }

        if ($message->chatId === $channel->operator_chat_id) {
            $this->deliverReply($channel, $messenger, $message);

            return;
        }

        // Бота могли добавить в посторонний чат: обращения принимаются только в личном диалоге.
        if (! $message->isDialog) {
            return;
        }

        $chat = $channel->chats()->firstOrNew(['messenger_user_id' => $message->senderId]);
        $chat->fill(['chat_id' => $message->chatId, 'name' => $message->senderName, 'username' => $message->senderUsername]);

        $user = $message->startPayload === null ? null : $this->userFrom($message->startPayload);

        if ($user !== null) {
            $chat->user()->associate($user);
            $chat->workspace()->associate($user->workspace_id);
        }

        // Боту пишут и посетители чужих форм, открытых в нём: поддержка отвечает только тем, кто пришёл из кабинета.
        if ($chat->user_id === null) {
            return;
        }

        $chat->save();

        if ($message->startPayload !== null) {
            $messenger->send($token, $message->chatId, 'Здравствуйте! Это поддержка '.config('app.name').'. Напишите вопрос — ответим в этом чате.');

            return;
        }

        foreach ($messenger->relay($token, $channel->operator_chat_id, $message, $this->header($chat)) as $operatorMessageId) {
            if ($operatorMessageId !== '') {
                $chat->relays()->create(['operator_message_id' => $operatorMessageId]);
            }
        }
    }

    /**
     * Ответ оператора на пересланное сообщение уходит человеку, который его написал.
     */
    private function deliverReply(SupportChannel $channel, Messenger $messenger, IncomingMessage $message): void
    {
        if ($message->replyToMessageId === null) {
            return;
        }

        $relay = SupportRelay::query()
            ->where('operator_message_id', $message->replyToMessageId)
            ->whereRelation('chat', 'support_channel_id', $channel->id)
            ->with('chat')
            ->first();

        if ($relay === null) {
            return;
        }

        if ($messenger->relay($channel->bot->token, $relay->chat->chat_id, $message) === []) {
            $messenger->send($channel->bot->token, $channel->operator_chat_id, "Ответ не доставлен: {$relay->chat->name} остановил бота или удалил диалог.");
        }
    }

    /** Строки над сообщением в чате операторов: кто пишет и из какого аккаунта. */
    private function header(SupportChat $chat): string
    {
        $author = $chat->name.($chat->username === null ? '' : " (@{$chat->username})");
        $account = $chat->user->email.($chat->workspace === null ? '' : ", пространство «{$chat->workspace->name}»");

        return "От: {$author}\nАккаунт: {$account}";
    }

    /** Пользователь кабинета по параметру запуска бота; null — параметра нет или он подделан. */
    private function userFrom(string $payload): ?User
    {
        if (preg_match('/^u(\d{1,18})-([a-f0-9]{32})$/', $payload, $matches) !== 1 || ! hash_equals($this->signature((int) $matches[1]), $matches[2])) {
            return null;
        }

        return User::query()->find((int) $matches[1]);
    }

    private function signature(int $userId): string
    {
        return substr(hash_hmac('sha256', "support:{$userId}", (string) config('app.key')), 0, 32);
    }
}
