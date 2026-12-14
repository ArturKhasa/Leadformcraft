<?php

namespace App\Console\Commands;

use App\Enums\SocialNetwork;
use App\Models\SupportChannel;
use App\Support\SupportDesk\IncomingMessage;
use App\Support\SupportDesk\SupportDesk;
use App\Support\SupportDesk\TelegramMessenger;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Throwable;

#[Signature('support:poll-telegram {--once : Один раз спросить сообщения и выйти} {--max-time=3600 : Через сколько секунд завершиться, чтобы supervisor запустил процесс заново}')]
#[Description('Забирает у Telegram сообщения ботам поддержки (getUpdates) и передаёт их операторам; работает постоянно под supervisor')]
class PollTelegramSupport extends Command
{
    /** Сколько секунд Telegram держит запрос открытым, пока сообщений нет. */
    private const int LONG_POLL = 25;

    private bool $stopping = false;

    public function handle(SupportDesk $desk, TelegramMessenger $telegram): int
    {
        // Остановку дожидаемся между запросами, чтобы не бросить сообщение на полпути.
        $this->trap([SIGTERM, SIGINT], function (): void {
            $this->stopping = true;
        });

        $once = (bool) $this->option('once');
        $deadline = now()->addSeconds((int) $this->option('max-time'));

        do {
            $channels = SupportChannel::query()
                ->whereRelation('bot', 'platform', SocialNetwork::Telegram->value)
                ->with('bot')
                ->get();

            if ($channels->isEmpty() && ! $once) {
                Sleep::for(10)->seconds();
            }

            // Долгий запрос к одному боту задержал бы сообщения остальных.
            $timeout = $once ? 0 : ($channels->count() === 1 ? self::LONG_POLL : 3);

            foreach ($channels as $channel) {
                $this->poll($channel, $desk, $telegram, $timeout);
            }
        } while (! $once && ! $this->stopping && now()->lessThan($deadline));

        return self::SUCCESS;
    }

    /**
     * Забирает новые сообщения одного бота. Обновление считается принятым только после обработки:
     * если Telegram или прокси недоступны, оно придёт снова в следующем запросе.
     */
    private function poll(SupportChannel $channel, SupportDesk $desk, TelegramMessenger $telegram, int $timeout): void
    {
        try {
            $updates = $telegram->updates($channel->bot->token, $channel->update_offset, $timeout);

            if ($updates === null) {
                // Чаще всего у бота снова включён вебхук: с ним Telegram не отдаёт сообщения по запросу.
                $telegram->subscribe($channel->bot->token, '', '');
                Sleep::for(5)->seconds();

                return;
            }

            foreach ($updates as $update) {
                if (! is_array($update) || ! is_int($update['update_id'] ?? null)) {
                    continue;
                }

                $message = $telegram->parse($update);

                if ($message !== null) {
                    $this->deliver($channel, $desk, $message);
                }

                $channel->forceFill(['update_offset' => $update['update_id'] + 1])->save();
            }
        } catch (ConnectionException|RequestException $exception) {
            // Текст ошибки содержит адрес запроса с токеном бота, поэтому в журнал идёт только её вид.
            Log::warning('Бот поддержки Telegram: запрос не прошёл, повторим.', ['bot' => $channel->bot->username, 'exception' => $exception::class]);
            Sleep::for(5)->seconds();
        }
    }

    /**
     * @throws ConnectionException|RequestException
     */
    private function deliver(SupportChannel $channel, SupportDesk $desk, IncomingMessage $message): void
    {
        try {
            $desk->handle($channel, $message);
        } catch (ConnectionException|RequestException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            // Сообщение, на котором падает наш код, не должно останавливать остальные.
            report($exception);
        }
    }
}
