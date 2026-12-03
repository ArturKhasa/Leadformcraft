<?php

namespace App\Support\Max;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Клиент Bot API MAX. Нужен только для того, чтобы узнать по токену, что это за бот.
 *
 * @see https://dev.max.ru/docs-api/methods/GET/me
 */
final class MaxBotApi
{
    /**
     * Сведения о боте по токену доступа или null, если токен не подошёл.
     *
     * @return array{id: int, username: string, name: string}|null
     *
     * @throws ConnectionException если MAX недоступен
     */
    public function bot(string $token): ?array
    {
        $response = Http::baseUrl(config('services.max.api_url'))
            // Сертификат API выпущен Минцифры; доверяем этому корню только для запросов к MAX.
            ->withOptions(['verify' => config('services.max.ca_bundle')])
            ->withHeaders(['Authorization' => $token])
            ->acceptJson()
            ->timeout(10)
            ->get('/me');

        if ($response->clientError()) {
            return null;
        }

        $response->throw();

        $id = $response->json('user_id');
        $username = $response->json('username');

        if (! is_int($id) || ! is_string($username) || ! preg_match('/^[A-Za-z0-9_.-]{1,64}$/', $username) || $response->json('is_bot') !== true) {
            return null;
        }

        return [
            'id' => $id,
            'username' => $username,
            'name' => mb_substr((string) ($response->json('first_name') ?? $response->json('name') ?? $username), 0, 255),
        ];
    }
}
