<?php

namespace App\Support\Social;

use App\Enums\SocialNetwork;
use App\Models\Form;
use App\Models\MaxBot;
use App\Support\Max\MaxInitData;
use Illuminate\Http\Request;

/**
 * Определяет, открыта ли публичная форма из мини-приложения соцсети, и кем.
 *
 * MAX и Telegram: клиент присылает ник бота (maxBot / tgBot) и подписанные данные запуска в заголовке.
 * Данные принимаются, только если бот доступен пространству формы (свой или общий) и подпись сходится с его токеном.
 * VK и Одноклассники: клиент присылает параметры запуска, подписанные ключом мини-приложения сервиса.
 * Во всех остальных случаях форма работает как обычная веб-страница.
 */
final class LaunchResolver
{
    public const string MAX_HEADER = 'X-Max-Init-Data';

    public const string TELEGRAM_HEADER = 'X-Telegram-Init-Data';

    public const string VK_HEADER = 'X-Vk-Launch-Params';

    public function resolve(Request $request, Form $form): ?Launch
    {
        return $this->fromBot($request, $form, SocialNetwork::Max, self::MAX_HEADER, 'maxBot')
            ?? $this->fromBot($request, $form, SocialNetwork::Telegram, self::TELEGRAM_HEADER, 'tgBot')
            ?? $this->fromVk($request);
    }

    private function fromBot(Request $request, Form $form, SocialNetwork $network, string $header, string $parameter): ?Launch
    {
        $initData = $request->header($header);
        $username = $request->query($parameter);

        if (! is_string($initData) || $initData === '' || ! is_string($username) || $username === '') {
            return null;
        }

        // Подходит бот пространства формы (его подключил админ) или общий бот сервиса.
        $bot = MaxBot::query()
            ->where('platform', $network)
            ->where('username', $username)
            ->availableTo($form->workspace_id)
            ->first();

        if ($bot === null) {
            return null;
        }

        // Telegram подписывает данные запуска тем же способом, что и MAX.
        $data = MaxInitData::verify($initData, $bot->token, (int) config("services.{$network->value}.init_data_max_age"));

        return $data === null ? null : new Launch(
            network: $network,
            userId: $data->userId,
            firstName: $data->firstName,
            lastName: $data->lastName,
            username: $data->username,
            chatId: $data->chatId,
            bot: $bot,
        );
    }

    private function fromVk(Request $request): ?Launch
    {
        $query = $request->header(self::VK_HEADER);
        $secret = config('services.vk.secret');

        if (! is_string($query) || blank($secret)) {
            return null;
        }

        $appIds = array_values(array_filter([(string) config('services.vk.app_id'), (string) config('services.vk.ok_app_id')]));

        return VkLaunchParams::verify($query, $secret, $appIds, (int) config('services.vk.launch_max_age'));
    }
}
