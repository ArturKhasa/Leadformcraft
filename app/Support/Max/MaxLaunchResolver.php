<?php

namespace App\Support\Max;

use App\Models\Form;
use App\Models\MaxBot;
use Illuminate\Http\Request;

/**
 * Определяет, открыта ли публичная форма из мини-приложения MAX, и кем.
 *
 * Клиент присылает имя бота (maxBot) и подписанные данные запуска в заголовке X-Max-Init-Data.
 * Данные принимаются, только если бот доступен пространству формы (свой или общий) и подпись сходится с его токеном;
 * иначе форма работает как обычная веб-страница.
 */
final class MaxLaunchResolver
{
    public const string HEADER = 'X-Max-Init-Data';

    /**
     * @return array{0: MaxBot, 1: MaxLaunch}|null
     */
    public function resolve(Request $request, Form $form): ?array
    {
        $initData = $request->header(self::HEADER);
        $username = $request->query('maxBot');

        if (! is_string($initData) || $initData === '' || ! is_string($username) || $username === '') {
            return null;
        }

        // Подходит бот пространства формы (его подключил админ) или общий бот сервиса.
        $bot = MaxBot::query()->where('username', $username)->availableTo($form->workspace_id)->first();

        if ($bot === null) {
            return null;
        }

        $launch = MaxInitData::verify($initData, $bot->token, (int) config('services.max.init_data_max_age'));

        return $launch === null ? null : [$bot, $launch];
    }
}
