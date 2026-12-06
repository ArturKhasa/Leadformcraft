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
     * @var array<string, array{title: string, metaTitle: string, description: string}>
     */
    public const array GUIDES = [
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
     * Time of the last change of a guide: its text lives in the view, so the view's modification time.
     */
    public static function lastModified(string $slug): Carbon
    {
        return Carbon::createFromTimestamp(filemtime(resource_path("views/guides/{$slug}.blade.php")));
    }

    public function index(): View
    {
        return view('guides.index', ['guides' => self::GUIDES]);
    }

    public function show(string $slug): View
    {
        abort_unless(isset(self::GUIDES[$slug]), 404);

        return view("guides.{$slug}", [
            'slug' => $slug,
            'guide' => self::GUIDES[$slug],
            'guides' => self::GUIDES,
            'lastModified' => self::lastModified($slug),
        ]);
    }
}
