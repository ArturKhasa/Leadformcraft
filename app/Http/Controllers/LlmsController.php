<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

class LlmsController extends Controller
{
    /**
     * llms.txt of the landing domain: a short factual summary of the service with links to its pages,
     * in the Markdown layout AI assistants look for.
     */
    public function __invoke(): Response
    {
        $hasVk = filled(config('services.vk.secret')) && filled(config('services.vk.app_id'));
        $hasOk = $hasVk && filled(config('services.vk.ok_app_id'));
        $platforms = array_filter(['MAX', $hasVk ? 'ВКонтакте' : null, 'Telegram', $hasOk ? 'Одноклассники' : null]);

        $lines = [
            '# LeadFormCraft',
            '',
            '> LeadFormCraft — онлайн-конструктор лид-форм. Форма заявки открывается в мини-приложении соцсети или мессенджера ('.implode(', ', $platforms).'), по прямой ссылке и на сайте. Имя подставляется из профиля, телефон передаётся одним нажатием.',
            '',
            'Что умеет сервис:',
            '',
            '- Конструктор форм: контактные поля, вопросы с вариантами ответа и картинками, текст, изображения, обложка, цветовая тема.',
            '- Упущенные заявки: сохраняются данные тех, кто начал заполнять форму и не отправил её.',
            '- Аналитика: просмотры, заявки, конверсия по дням и по шагам формы, разбивка по источникам и UTM-меткам.',
            '- UTM-метки сохраняются в заявке на любой площадке, включая мини-приложения мессенджеров.',
            '- Передача заявок в CRM через вебхук с подписью, повторными попытками и журналом доставки.',
            '- Общее пространство для команды: админ и участники.',
            '',
            '## Страницы',
            '',
            '- [Главная]('.route('landing').'): обзор возможностей',
            '- [Тарифы]('.route('landing.pricing').'): цены и лимиты',
            '- [Инструкции]('.route('landing.guides.index').'): пошаговые руководства',
            '',
            '## Инструкции',
            '',
        ];

        foreach (GuideController::available() as $slug => $guide) {
            $lines[] = '- ['.$guide['title'].']('.route('landing.guides.show', $slug).'): '.$guide['description'];
        }

        array_push($lines, '', '## Тарифы', '');

        foreach (config('tariffs.plans') as $plan) {
            $lines[] = '- '.$plan['name'].': '.((int) $plan['price'] === 0 ? 'бесплатно' : $plan['price'].' ₽ за 30 дней')
                .', активных форм — '.$plan['max_forms']
                .', заявок за 30 дней — '.($plan['max_leads'] ?? 'без ограничений');
        }

        return response(implode("\n", $lines)."\n")->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
