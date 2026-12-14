<?php

namespace App\Support\Social;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Клиент Bot API Telegram. Нужен только для того, чтобы узнать по токену, что это за бот.
 *
 * @see https://core.telegram.org/bots/api#getme
 */
final class TelegramBotApi
{
    /**
     * Сведения о боте по токену или null, если токен не подошёл.
     *
     * @return array{id: int, username: string, name: string}|null
     *
     * @throws ConnectionException если Telegram недоступен
     */
    public function bot(string $token): ?array
    {
        // Токен становится частью адреса, поэтому сначала проверяем его вид: «123456:ABC-DEF…»
        if (! preg_match('/^\d{3,20}:[A-Za-z0-9_-]{20,100}$/', $token)) {
            return null;
        }

        $response = Http::baseUrl(config('services.telegram.api_url'))
            ->withOptions(array_filter(['proxy' => config('services.telegram.proxy')]))
            ->acceptJson()->connectTimeout(4)->timeout(8)->get("/bot{$token}/getMe");

        if ($response->clientError()) {
            return null;
        }

        $response->throw();

        $id = $response->json('result.id');
        $username = $response->json('result.username');

        if (! is_int($id) || ! is_string($username) || ! preg_match('/^[A-Za-z0-9_]{1,64}$/', $username) || $response->json('result.is_bot') !== true) {
            return null;
        }

        return [
            'id' => $id,
            'username' => $username,
            'name' => mb_substr((string) ($response->json('result.first_name') ?? $username), 0, 255),
        ];
    }
}
