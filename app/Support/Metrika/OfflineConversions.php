<?php

namespace App\Support\Metrika;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Http;

/**
 * Офлайн-конверсии Яндекс Метрики: регистрация и оплата происходят в приложении, где счётчика нет,
 * поэтому о них сообщает сервер. Метрика находит визит по ClientID посетителя или по id клика в Директе.
 */
final class OfflineConversions
{
    /**
     * Настроена ли отправка: без токена или счётчика конверсии не отправляются.
     */
    public function isEnabled(): bool
    {
        return filled(config('services.yandex_metrika.token')) && filled(config('services.yandex_metrika.counter_id'));
    }

    /**
     * Можно ли связать пользователя с визитом.
     */
    public function canTrack(User $user): bool
    {
        return filled($user->ym_client_id) || filled($user->yclid);
    }

    /**
     * Загружает одну конверсию. $price — сумма в рублях, null — конверсия без дохода.
     */
    public function upload(User $user, string $target, CarbonInterface $happenedAt, ?int $price = null): void
    {
        // ClientID точнее: клик в Директе один, а посетитель мог приходить несколько раз
        [$column, $type, $id] = filled($user->ym_client_id)
            ? ['ClientId', 'CLIENT_ID', $user->ym_client_id]
            : ['Yclid', 'YCLID', $user->yclid];

        $header = [$column, 'Target', 'DateTime'];
        $row = [$id, $target, $happenedAt->getTimestamp()];

        if ($price !== null) {
            array_push($header, 'Price', 'Currency');
            array_push($row, $price, 'RUB');
        }

        Http::connectTimeout(5)
            ->timeout(20)
            ->withHeaders(['Authorization' => 'OAuth '.config('services.yandex_metrika.token')])
            ->attach('file', implode(',', $header)."\n".implode(',', $row)."\n", 'conversions.csv')
            ->post(sprintf(
                '%s/management/v1/counter/%d/offline_conversions/upload?client_id_type=%s',
                rtrim(config('services.yandex_metrika.api_url'), '/'),
                config('services.yandex_metrika.counter_id'),
                $type,
            ))
            ->throw();
    }
}
