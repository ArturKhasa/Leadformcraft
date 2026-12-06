<?php

namespace App\Console\Commands;

use App\Models\MaxBot;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('max:share-bot {username : Ник подключённого бота без @} {--platform=max : Мессенджер бота: max или telegram} {--revoke : Снова сделать бота доступным только своему пространству}')]
#[Description('Делает подключённого бота MAX или Telegram общим: в нём смогут открываться формы всех пространств')]
class ShareMaxBot extends Command
{
    public function handle(): int
    {
        $bot = MaxBot::query()
            ->where('platform', $this->option('platform'))
            ->where('username', ltrim((string) $this->argument('username'), '@'))
            ->first();

        if ($bot === null) {
            $this->error('Бот с таким ником не подключён. Сначала добавьте его в разделе «Чат-боты».');

            return self::FAILURE;
        }

        // is_shared намеренно не входит в массовое заполнение: общий бот назначается только этой командой.
        $bot->forceFill(['is_shared' => ! $this->option('revoke')])->save();

        $this->info($bot->is_shared
            ? "Бот «{$bot->name}» (@{$bot->username}) теперь общий для всех пространств."
            : "Бот «{$bot->name}» (@{$bot->username}) снова доступен только своему пространству.");

        return self::SUCCESS;
    }
}
