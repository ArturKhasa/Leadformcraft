<?php

namespace App\Support\Social;

use App\Enums\SocialNetwork;

/**
 * Проверка подписи параметров запуска мини-приложения VK. Одноклассники запускают то же приложение
 * с теми же параметрами и тем же ключом, добавляя vk_client=ok.
 *
 * Алгоритм из документации VK: параметры vk_* сортируются по ключу и собираются в строку запроса;
 * подпись — HMAC-SHA256 с защищённым ключом приложения в base64url без «=».
 *
 * @see https://dev.vk.com/ru/mini-apps/development/launch-params-sign
 */
final class VkLaunchParams
{
    /**
     * Возвращает запуск, если подпись верна, приложение наше и параметры не старше $maxAge секунд.
     *
     * @param  list<string>  $appIds  id приложения в VK и в Одноклассниках
     */
    public static function verify(string $query, string $secret, array $appIds, int $maxAge): ?Launch
    {
        $query = ltrim($query, '?');

        if ($query === '' || $secret === '' || strlen($query) > 4096) {
            return null;
        }

        parse_str($query, $params);
        $sign = $params['sign'] ?? null;
        $signed = array_filter(
            $params,
            fn (mixed $value, int|string $key): bool => is_string($value) && str_starts_with((string) $key, 'vk_'),
            ARRAY_FILTER_USE_BOTH,
        );

        if (! is_string($sign) || $signed === []) {
            return null;
        }

        ksort($signed, SORT_STRING);
        $expected = rtrim(strtr(base64_encode(hash_hmac('sha256', http_build_query($signed), $secret, true)), '+/', '-_'), '=');

        if (! hash_equals($expected, $sign)) {
            return null;
        }

        $userId = $signed['vk_user_id'] ?? '';
        $timestamp = $signed['vk_ts'] ?? '';

        if (! in_array($signed['vk_app_id'] ?? '', $appIds, true) || ! ctype_digit($userId) || (int) $userId <= 0) {
            return null;
        }

        if (! ctype_digit($timestamp) || time() - (int) $timestamp > $maxAge) {
            return null;
        }

        return new Launch(
            network: ($signed['vk_client'] ?? null) === 'ok' ? SocialNetwork::Ok : SocialNetwork::Vk,
            userId: (int) $userId,
        );
    }
}
