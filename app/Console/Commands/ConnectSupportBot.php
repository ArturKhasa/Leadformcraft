<?php

namespace App\Console\Commands;

use App\Models\MaxBot;
use App\Models\SupportChannel;
use App\Support\SupportDesk\SupportDesk;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('support:connect-bot {username : Ник подключённого бота без @} {--platform=max : Мессенджер бота: max или telegram} {--disconnect : Перестать принимать обращения через этого бота}')]
#[Description('Делает подключённого бота MAX или Telegram ботом поддержки сервиса и выдаёт код для привязки чата операторов')]
class ConnectSupportBot extends Command
{
    public function handle(SupportDesk $desk): int
    {
        $bot = MaxBot::query()
            ->where('platform', $this->option('platform'))
            ->where('username', ltrim((string) $this->argument('username'), '@'))
            ->first();

        if ($bot === null) {
            $this->error('Бот с таким ником не подключён. Сначала добавьте его в разделе «Чат-боты».');

            return self::FAILURE;
        }

        $messenger = $desk->messenger($bot);
        $channel = SupportChannel::query()->whereBelongsTo($bot, 'bot')->first();

        if ($this->option('disconnect')) {
            if ($channel !== null) {
                $messenger->unsubscribe($bot->token, $channel->webhookUrl());
                $channel->delete();
            }

            $this->info("Бот @{$bot->username} больше не принимает обращения в поддержку.");

            return self::SUCCESS;
        }

        // Повторный запуск выдаёт новый код: так чат операторов меняют на другой.
        $channel ??= (new SupportChannel)->bot()->associate($bot);
        $channel->fill(['webhook_secret' => Str::random(48), 'link_code' => Str::upper(Str::random(8))])->save();

        if (! $messenger->subscribe($bot->token, $channel->webhookUrl(), $channel->webhook_secret)) {
            $this->error('Мессенджер не принял адрес для сообщений бота. Проверьте токен бота и что сайт открывается по HTTPS.');

            return self::FAILURE;
        }

        $this->info("Бот «{$bot->name}» (@{$bot->username}) принимает обращения в поддержку.");
        $this->line('Добавьте его в чат операторов и отправьте там сообщение:');
        $this->line("/operators {$channel->link_code}");

        return self::SUCCESS;
    }
}
