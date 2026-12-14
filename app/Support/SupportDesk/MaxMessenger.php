<?php

namespace App\Support\SupportDesk;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Бот поддержки в MAX.
 *
 * @see https://dev.max.ru/docs-api/methods/POST/subscriptions
 * @see https://dev.max.ru/docs-api/methods/POST/messages
 */
final class MaxMessenger implements Messenger
{
    private const int TEXT_LIMIT = 4000;

    public function secretHeader(): string
    {
        return 'X-Max-Bot-Api-Secret';
    }

    public function subscribe(string $token, string $url, string $secret): bool
    {
        $response = $this->request($token)->post('/subscriptions', [
            'url' => $url,
            'update_types' => ['message_created', 'bot_started'],
            'secret' => $secret,
        ]);

        return ! $this->refused($response) && $response->json('success') === true;
    }

    public function unsubscribe(string $token, string $url): bool
    {
        $response = $this->request($token)->withQueryParameters(['url' => $url])->delete('/subscriptions');

        return ! $this->refused($response) && $response->json('success') === true;
    }

    public function parse(array $update): ?IncomingMessage
    {
        return match ($update['update_type'] ?? null) {
            'bot_started' => $this->parseStart($update),
            'message_created' => $this->parseMessage($update),
            default => null,
        };
    }

    public function send(string $token, int $chatId, string $text): ?string
    {
        return $this->post($token, $chatId, ['text' => mb_substr($text, 0, self::TEXT_LIMIT)]);
    }

    public function relay(string $token, int $chatId, IncomingMessage $message, ?string $header = null): array
    {
        // Вложения уходят пересылкой исходного сообщения, текст — новым сообщением от имени бота.
        $body = $message->hasAttachments
            ? ['text' => $header, 'link' => ['type' => 'forward', 'mid' => $message->messageId]]
            : ['text' => mb_substr($header === null ? $message->text : $header."\n\n".$message->text, 0, self::TEXT_LIMIT)];

        $id = $this->post($token, $chatId, $body);

        return $id === null ? [] : [$id];
    }

    /**
     * Человек нажал «Начать» в диалоге с ботом, возможно по ссылке с параметром.
     *
     * @param  array<string, mixed>  $update
     */
    private function parseStart(array $update): ?IncomingMessage
    {
        $user = $update['user'] ?? null;

        if (! is_array($user) || ! is_int($user['user_id'] ?? null) || ! is_int($update['chat_id'] ?? null)) {
            return null;
        }

        return new IncomingMessage(
            chatId: $update['chat_id'],
            isDialog: true,
            senderId: $user['user_id'],
            senderName: $this->name($user),
            senderUsername: $this->username($user),
            messageId: '',
            text: '',
            hasAttachments: false,
            replyToMessageId: null,
            startPayload: is_string($update['payload'] ?? null) ? $update['payload'] : '',
        );
    }

    /**
     * @param  array<string, mixed>  $update
     */
    private function parseMessage(array $update): ?IncomingMessage
    {
        $message = $update['message'] ?? null;
        $sender = $message['sender'] ?? null;
        $recipient = $message['recipient'] ?? null;
        $body = $message['body'] ?? null;

        if (! is_array($sender) || ! is_array($recipient) || ! is_array($body)
            || ! is_int($sender['user_id'] ?? null) || ! is_int($recipient['chat_id'] ?? null) || ! is_string($body['mid'] ?? null)
            || ($sender['is_bot'] ?? false) === true) {
            return null;
        }

        $text = is_string($body['text'] ?? null) ? $body['text'] : '';
        $link = $message['link'] ?? null;
        $replyTo = is_array($link) && ($link['type'] ?? null) === 'reply' ? ($link['message']['mid'] ?? null) : null;

        return new IncomingMessage(
            chatId: $recipient['chat_id'],
            isDialog: ($recipient['chat_type'] ?? null) === 'dialog',
            senderId: $sender['user_id'],
            senderName: $this->name($sender),
            senderUsername: $this->username($sender),
            messageId: $body['mid'],
            text: $text,
            hasAttachments: ! empty($body['attachments']),
            replyToMessageId: is_string($replyTo) ? $replyTo : null,
            startPayload: IncomingMessage::startPayloadIn($text),
        );
    }

    /**
     * @param  array<string, mixed>  $user
     */
    private function name(array $user): string
    {
        $name = trim(($user['first_name'] ?? '').' '.($user['last_name'] ?? '')) ?: (string) ($user['name'] ?? '');

        return mb_substr($name, 0, 255) ?: 'Без имени';
    }

    /**
     * @param  array<string, mixed>  $user
     */
    private function username(array $user): ?string
    {
        return is_string($user['username'] ?? null) ? mb_substr($user['username'], 0, 255) : null;
    }

    /**
     * Отправляет сообщение в чат и возвращает его id; null — MAX отказал.
     *
     * @param  array<string, mixed>  $body
     */
    private function post(string $token, int $chatId, array $body): ?string
    {
        $response = $this->request($token)->withQueryParameters(['chat_id' => $chatId])->post('/messages', $body);

        if ($this->refused($response)) {
            return null;
        }

        $id = $response->json('message.body.mid');

        return is_string($id) ? $id : '';
    }

    /** Отказал ли MAX в запросе; сбой сервера и просьба повторить позже — исключение. */
    private function refused(Response $response): bool
    {
        if ($response->clientError() && $response->status() !== 429) {
            return true;
        }

        $response->throw();

        return false;
    }

    private function request(string $token): PendingRequest
    {
        return Http::baseUrl(config('services.max.api_url'))
            // Сертификат API выпущен Минцифры; доверяем этому корню только для запросов к MAX.
            ->withOptions(['verify' => config('services.max.ca_bundle')])
            ->withHeaders(['Authorization' => $token])
            ->acceptJson()
            ->connectTimeout(4)
            ->timeout(10);
    }
}
