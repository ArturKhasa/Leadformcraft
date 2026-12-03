<?php

namespace App\Support\Max;

/**
 * Проверка подписи данных запуска мини-приложения MAX (WebAppData / initData).
 *
 * Алгоритм из документации MAX: значения декодируются, пары кроме hash сортируются по ключу
 * и склеиваются через перевод строки; подпись — HMAC-SHA256 с ключом HMAC-SHA256("WebAppData", токен бота).
 *
 * @see https://dev.max.ru/docs/webapps/validation
 */
final class MaxInitData
{
    /**
     * Возвращает данные запуска, если подпись верна и данные не старше $maxAge секунд.
     */
    public static function verify(string $initData, string $botToken, int $maxAge): ?MaxLaunch
    {
        if ($initData === '' || $botToken === '' || strlen($initData) > 8192) {
            return null;
        }

        $params = self::parse($initData);
        $hash = $params['hash'] ?? null;

        if ($params === null || ! is_string($hash)) {
            return null;
        }

        unset($params['hash']);
        ksort($params, SORT_STRING);

        $checkString = implode("\n", array_map(
            fn (string $key, string $value): string => "{$key}={$value}",
            array_keys($params),
            $params,
        ));

        $secret = hash_hmac('sha256', $botToken, 'WebAppData', true);

        if (! hash_equals(hash_hmac('sha256', $checkString, $secret), strtolower($hash))) {
            return null;
        }

        $authDate = $params['auth_date'] ?? '';

        if (! ctype_digit($authDate) || time() - (int) $authDate > $maxAge) {
            return null;
        }

        $user = json_decode($params['user'] ?? '', true);
        $chat = json_decode($params['chat'] ?? '', true);

        if (! is_array($user) || ! is_int($user['id'] ?? null) || $user['id'] <= 0) {
            return null;
        }

        return new MaxLaunch(
            userId: $user['id'],
            firstName: self::text($user['first_name'] ?? null),
            lastName: self::text($user['last_name'] ?? null),
            username: self::text($user['username'] ?? null),
            chatId: is_array($chat) && is_int($chat['id'] ?? null) ? $chat['id'] : null,
            startParam: self::text($params['start_param'] ?? null),
        );
    }

    /**
     * Разбирает строку «ключ=значение&…»; повтор ключа делает данные недействительными.
     *
     * @return array<string, string>|null
     */
    private static function parse(string $initData): ?array
    {
        $params = [];

        foreach (explode('&', $initData) as $pair) {
            $position = strpos($pair, '=');

            if ($position === false || $position === 0) {
                return null;
            }

            $key = substr($pair, 0, $position);

            if (array_key_exists($key, $params)) {
                return null;
            }

            $params[$key] = urldecode(substr($pair, $position + 1));
        }

        return $params;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, 255) : null;
    }
}
