<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;

class GuideController extends Controller
{
    /**
     * Guides published on the landing domain, in display order. The text of each guide lives in
     * resources/views/guides/{slug}.blade.php.
     *
     * @var array<string, array{title: string, metaTitle: string, description: string, requiresVk?: bool}>
     */
    public const array GUIDES = [
        'chto-takoe-lid-forma' => [
            'title' => 'Что такое лид-форма и как она выглядит',
            'metaTitle' => 'Что такое лид-форма: как выглядит, примеры, где используется',
            'description' => 'Лид-форма — это короткая форма заявки, которая открывается прямо в соцсети или мессенджере. Как она выглядит, из чего состоит, где её размещают и чем она лучше формы на сайте.',
        ],
        'lid-forma-vk' => [
            'title' => 'Как создать лид-форму во ВКонтакте',
            'metaTitle' => 'Как создать и настроить лид-форму в ВК: пошаговая инструкция',
            'description' => 'Как сделать лид-форму во ВКонтакте и разместить её в кнопке действия, меню сообщества, постах и сообщениях. Настройка, ссылка на форму и частые ошибки.',
            'requiresVk' => true,
        ],
        'lid-forma-vk-reklama' => [
            'title' => 'Лид-форма в VK Рекламе: как настроить',
            'metaTitle' => 'Лид-форма в VK Рекламе и VK AdBlogger: настройка и UTM-метки',
            'description' => 'Как использовать лид-форму в объявлениях VK Рекламы и посевах VK AdBlogger: какую ссылку вставлять, как включить UTM-метки и почему нельзя сокращать ссылку.',
            'requiresVk' => true,
        ],
        'lid-forma-v-max' => [
            'title' => 'Как сделать лид-форму в MAX',
            'metaTitle' => 'Как сделать лид-форму в MAX: пошаговая инструкция',
            'description' => 'Пошагово: как создать лид-форму в MAX, открыть её в мини-приложении чат-бота, разместить ссылку в канале или рекламе и получать заявки.',
        ],
        'chat-bot-max-mini-prilozhenie' => [
            'title' => 'Как подключить своего чат-бота MAX к лид-форме',
            'metaTitle' => 'Лид-форма в мини-приложении MAX: подключение своего чат-бота',
            'description' => 'Как подключить своего чат-бота MAX, чтобы лид-форма открывалась в мини-приложении под названием вашей компании: токен доступа, ссылка мини-приложения, форма по умолчанию.',
        ],
        'lid-forma-telegram' => [
            'title' => 'Как сделать лид-форму в Telegram',
            'metaTitle' => 'Лид-форма в Telegram: форма заявки в мини-приложении бота',
            'description' => 'Как собрать лид-форму в Telegram: подключить бота через @BotFather, открыть форму в мини-приложении и получать заявки с именем и телефоном из профиля.',
        ],
        'bot-dlya-zayavok' => [
            'title' => 'Бот для приёма заявок в Telegram и MAX',
            'metaTitle' => 'Бот для приёма заявок в Telegram и MAX без программирования',
            'description' => 'Как сделать бота для приёма заявок в Telegram и MAX без программиста: форма в мини-приложении вместо переписки, телефон одним нажатием, заявки в CRM.',
        ],
        'zayavki-iz-reklamy-v-max' => [
            'title' => 'Как получать заявки из рекламы в MAX',
            'metaTitle' => 'Реклама в MAX: как получать заявки и считать результат',
            'description' => 'Куда вести рекламу в MAX, чтобы получать заявки, а не просто переходы: лид-форма в мини-приложении, метки для каждого размещения и подсчёт стоимости заявки.',
        ],
        'forma-zayavki-na-sayt' => [
            'title' => 'Как сделать форму заявки на сайт',
            'metaTitle' => 'Форма заявки на сайт: как сделать и встроить без программиста',
            'description' => 'Как добавить на сайт форму сбора заявок: готовый код для вставки, прямая ссылка на кнопку, предзаполнение полей и передача заявок в CRM.',
        ],
        'utm-metki-v-max' => [
            'title' => 'UTM-метки в MAX: как отслеживать рекламу',
            'metaTitle' => 'UTM-метки в MAX: как отследить, откуда пришла заявка',
            'description' => 'Почему обычные UTM-метки не работают в ссылках на мини-приложения MAX и как передать их в лид-форму, чтобы видеть источник каждой заявки.',
        ],
        'zayavki-iz-max-v-crm' => [
            'title' => 'Как передавать заявки из лид-формы MAX в CRM',
            'metaTitle' => 'Заявки из лид-формы MAX в CRM: настройка вебхука',
            'description' => 'Как настроить передачу заявок из лид-формы в CRM через вебхук: адрес, события, проверка подписи, повторные отправки и журнал доставки.',
        ],
    ];

    /**
     * Guides that match what the service can do right now: guides about VK are published only while
     * the service's VK mini app is configured, the same condition the share panel uses.
     *
     * @return array<string, array{title: string, metaTitle: string, description: string, requiresVk?: bool}>
     */
    public static function available(): array
    {
        $hasVk = filled(config('services.vk.secret')) && filled(config('services.vk.app_id'));

        return array_filter(self::GUIDES, fn (array $guide): bool => $hasVk || ! ($guide['requiresVk'] ?? false));
    }

    /**
     * Time of the last change of a guide: its text lives in the view, so the view's modification time.
     */
    public static function lastModified(string $slug): Carbon
    {
        return Carbon::createFromTimestamp(filemtime(resource_path("views/guides/{$slug}.blade.php")));
    }

    public function index(): View
    {
        return view('guides.index', ['guides' => self::available()]);
    }

    public function show(string $slug): View
    {
        $guides = self::available();

        abort_unless(isset($guides[$slug]), 404);

        return view("guides.{$slug}", [
            'slug' => $slug,
            'guide' => $guides[$slug],
            'guides' => $guides,
            'lastModified' => self::lastModified($slug),
        ]);
    }
}
