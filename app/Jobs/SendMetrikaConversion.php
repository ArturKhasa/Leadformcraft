<?php

namespace App\Jobs;

use App\Models\User;
use App\Support\Metrika\OfflineConversions;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Сообщает Яндекс Метрике о достижении цели пользователем: регистрация или оплата тарифа.
 */
class SendMetrikaConversion implements ShouldQueue
{
    use Queueable;

    /**
     * Метрика отклоняет конверсию, время которой ещё не наступило по её часам, поэтому отправка идёт с задержкой.
     */
    public const int DELAY_SECONDS = 120;

    public int $tries = 5;

    /**
     * Паузы между повторами в секундах.
     *
     * @var list<int>
     */
    public array $backoff = [60, 300, 900, 3600];

    /**
     * @param  string  $goal  ключ цели из config('services.yandex_metrika.goals')
     * @param  int  $happenedAt  время события, Unix-время
     * @param  int|null  $price  сумма в рублях
     */
    public function __construct(public User $user, public string $goal, public int $happenedAt, public ?int $price = null) {}

    /**
     * Ставит отправку в очередь, если она настроена и пользователя можно связать с визитом.
     */
    public static function dispatchFor(User $user, string $goal, ?int $price = null): void
    {
        $conversions = app(OfflineConversions::class);

        if (! $conversions->isEnabled() || ! $conversions->canTrack($user)) {
            return;
        }

        self::dispatch($user, $goal, now()->getTimestamp(), $price)
            ->delay(self::DELAY_SECONDS)
            ->afterCommit();
    }

    public function handle(OfflineConversions $conversions): void
    {
        $target = config("services.yandex_metrika.goals.{$this->goal}");

        if (! $conversions->isEnabled() || ! $conversions->canTrack($this->user) || blank($target)) {
            return;
        }

        $conversions->upload($this->user, $target, CarbonImmutable::createFromTimestamp($this->happenedAt), $this->price);
    }
}
