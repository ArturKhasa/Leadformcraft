<?php

namespace App\Support\SupportDesk;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * Бот поддержки в Telegram.
 *
 * @see https://core.telegram.org/bots/api#getupdates
 */
final class TelegramMessenger implements Messenger
{
    private const int TEXT_LIMIT = 4096;

    public function secretHeader(): string
    {
        return 'X-Telegram-Bot-Api-Secret-Token';
    }

    /**
     * Сообщения бот забирает сам запросами getUpdates (команда support:poll-telegram): так работает и там,
     * куда Telegram не может достучаться. Вебхук при этом должен быть выключен, иначе getUpdates не отвечает.
     */
    public function subscribe(string $token, string $url, string $secret): bool
    {
        return $this->call($token, 'deleteWebhook') !== null;
    }

    public function unsubscribe(string $token, string $url): bool
    {
        return true;
    }

    /**
     * Новые сообщения боту, начиная с обновления $offset; null — Telegram отказал (включён вебхук или токен отозван).
     *
     * @param  int  $timeout  сколько секунд ждать, пока сообщений нет
     * @return list<array<string, mixed>>|null
     *
     * @throws ConnectionException|RequestException
     */
    public function updates(string $token, ?int $offset, int $timeout): ?array
    {
        $updates = $this->call($token, 'getUpdates', [
            ...($offset === null ? [] : ['offset' => $offset]),
            'timeout' => $timeout,
            'allowed_updates' => ['message'],
        ], $timeout + 10);

        return $updates === null ? null : array_values($updates);
    }

    public function parse(array $update): ?IncomingMessage
    {
        $message = $update['message'] ?? null;
        $from = $message['from'] ?? null;
        $chat = $message['chat'] ?? null;

        if (! is_array($from) || ! is_array($chat) || ! is_int($from['id'] ?? null) || ! is_int($chat['id'] ?? null) || ! is_int($message['message_id'] ?? null)) {
            return null;
        }

        $text = is_string($message['text'] ?? null) ? $message['text'] : '';
        $username = $from['username'] ?? null;
        $replyTo = $message['reply_to_message']['message_id'] ?? null;

        return new IncomingMessage(
            chatId: $chat['id'],
            isDialog: ($chat['type'] ?? null) === 'private',
            senderId: $from['id'],
            senderName: mb_substr(trim(($from['first_name'] ?? '').' '.($from['last_name'] ?? '')), 0, 255) ?: 'Без имени',
            senderUsername: is_string($username) ? mb_substr($username, 0, 255) : null,
            messageId: (string) $message['message_id'],
            text: $text,
            // Всё, что не текст: фото, файл, голосовое — копируется как есть
            hasAttachments: ! isset($message['text']),
            replyToMessageId: is_int($replyTo) ? (string) $replyTo : null,
            startPayload: IncomingMessage::startPayloadIn($text),
        );
    }

    public function send(string $token, int $chatId, string $text): ?string
    {
        $sent = $this->call($token, 'sendMessage', ['chat_id' => $chatId, 'text' => mb_substr($text, 0, self::TEXT_LIMIT)]);

        return $sent === null ? null : (string) $sent['message_id'];
    }

    public function relay(string $token, int $chatId, IncomingMessage $message, ?string $header = null): array
    {
        if ($header !== null && ! $message->hasAttachments) {
            $id = $this->send($token, $chatId, $header."\n\n".$message->text);

            return $id === null ? [] : [$id];
        }

        $ids = [];

        if ($header !== null) {
            $id = $this->send($token, $chatId, $header);

            if ($id === null) {
                return [];
            }

            $ids[] = $id;
        }

        // Копия без пометки «переслано»: человек не видит, кто из операторов ответил.
        $copy = $this->call($token, 'copyMessage', [
            'chat_id' => $chatId,
            'from_chat_id' => $message->chatId,
            'message_id' => (int) $message->messageId,
        ]);

        return $copy === null ? [] : [...$ids, (string) $copy['message_id']];
    }

    /**
     * Вызывает метод Bot API и возвращает его result; null — Telegram отказал.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>|null
     *
     * @throws ConnectionException|RequestException
     */
    private function call(string $token, string $method, array $params = [], int $timeout = 10): ?array
    {
        $response = Http::baseUrl(config('services.telegram.api_url'))
            ->withOptions(array_filter(['proxy' => config('services.telegram.proxy')]))
            ->acceptJson()
            ->connectTimeout(4)
            ->timeout($timeout)
            ->post("/bot{$token}/{$method}", $params);

        // 429 — не отказ, а просьба повторить позже
        if ($response->clientError() && $response->status() !== 429) {
            return null;
        }

        $response->throw();

        $result = $response->json('result');

        return is_array($result) ? $result : [];
    }
}
