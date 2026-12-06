@php
    $appUrl = rtrim(config('app.url'), '/');
    $registerUrl = $appUrl.'/register';
    // Площадки на лендинге повторяют то, что доступно в сервисе: мини-приложение VK и OK включается настройками.
    $hasVk = filled(config('services.vk.secret')) && filled(config('services.vk.app_id'));
    $hasOk = $hasVk && filled(config('services.vk.ok_app_id'));
    $platforms = array_values(array_filter(['MAX', $hasVk ? 'ВКонтакте' : null, 'Telegram', $hasOk ? 'Одноклассниках' : null]));
    $platformList = implode(', ', array_slice($platforms, 0, -1)).' и '.end($platforms);
    $title = 'Конструктор лид-форм в '.$platformList.' — LeadFormCraft';
    $description = 'Конструктор лид-форм в '.$platformList.': форма открывается в мини-приложении, контакты подставляются из профиля. Упущенные лиды, аналитика, UTM-метки и передача заявок в CRM.';
    $faq = [
        ['Где можно разместить лид-форму?', 'В мини-приложениях '.$platformList.', по прямой ссылке и на сайте. Форма одна — заявки из всех источников попадают в общий список.'],
        ['Нужен ли свой чат-бот, чтобы открыть форму в MAX или Telegram?', 'В MAX форму можно сразу открыть через общего бота сервиса. Свой чат-бот в MAX или Telegram подключают, чтобы мини-приложение открывалось под названием компании, а бот мог написать клиенту.'],
        ['Как разместить форму на сайте?', 'Скопируйте готовый код для вставки и добавьте его на страницу — форма появится на сайте. Либо просто поставьте прямую ссылку на форму на кнопку или в меню.'],
        ['Как заявки попадают в CRM?', 'Через вебхук: сервис отправляет данные заявки на адрес вашей CRM или сервиса автоматизации сразу после отправки формы. Результат каждой отправки виден в журнале доставки.'],
        ['Что такое упущенный лид?', 'Это заявка человека, который открыл форму и начал её заполнять, но не отправил. Введённые данные сохраняются, и если он успел указать телефон или email, с ним можно связаться.'],
        ['Можно ли понять, какая реклама приносит заявки?', 'Да. UTM-метки из ссылки сохраняются в каждой заявке, в том числе при открытии формы в MAX, а аналитика показывает просмотры, заявки и конверсию по дням.'],
    ];
    $structuredData = [
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'Organization',
                '@id' => route('landing').'#organization',
                'name' => 'LeadFormCraft',
                'url' => route('landing'),
                'logo' => route('landing').'/apple-touch-icon.png',
            ],
            [
                '@type' => 'WebSite',
                '@id' => route('landing').'#website',
                'name' => 'LeadFormCraft',
                'url' => route('landing'),
                'inLanguage' => 'ru',
                'publisher' => ['@id' => route('landing').'#organization'],
            ],
            [
                '@type' => 'SoftwareApplication',
                'name' => 'LeadFormCraft',
                'description' => $description,
                'url' => route('landing'),
                'applicationCategory' => 'BusinessApplication',
                'operatingSystem' => 'Web',
                'inLanguage' => 'ru',
                'publisher' => ['@id' => route('landing').'#organization'],
            ],
            [
                '@type' => 'FAQPage',
                'mainEntity' => array_map(fn (array $item): array => [
                    '@type' => 'Question',
                    'name' => $item[0],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item[1]],
                ], $faq),
            ],
        ],
    ];
    $formGradient = 'linear-gradient(rgb(255, 77, 135) 0%, rgb(159, 64, 255) 100%)';
@endphp
<x-landing.layout :title="$title" :description="$description" :canonical="route('landing')" :structured-data="$structuredData">
    <section class="flex flex-col items-start gap-10 py-12 md:py-20">
        <h1 class="text-[clamp(2.5rem,1.6rem+4.4vw,4.75rem)] leading-none font-extrabold tracking-tight text-balance text-neutral-950">
            Конструктор лид-форм в&nbsp;{{ $platformList }}
        </h1>
        <p class="max-w-3xl text-[clamp(1.1rem,1rem+0.6vw,1.5rem)] leading-snug font-medium text-neutral-700">
            Находите клиентов там, где они уже есть, и не теряйте ни одной заявки: форма открывается прямо в соцсети или мессенджере, а заявки сразу уходят в вашу CRM.
        </p>
        <x-landing.cta :href="$registerUrl">Перейти в конструктор</x-landing.cta>
    </section>

    @if ($hasVk)
        <x-landing.feature title="Заявки из сообщества ВКонтакте — без рекламного бюджета">
            <p>В сообщество каждый день заходят люди, которым уже интересно ваше предложение. Лид-форма превращает таких посетителей в заявки — без затрат на рекламу.</p>
            <p>Поставьте ссылку на форму в кнопку действия, меню сообщества, пост или сообщение. Форма откроется внутри ВКонтакте, не уводя человека в браузер.</p>

            <x-slot:picture>
                <x-landing.phone label="Сообщество ВКонтакте: кнопка действия «Записаться» и пункт меню «Оставить заявку» ведут на форму">
                    <div class="flex items-center gap-3 border-b border-neutral-200 px-4 py-3">
                        <span class="flex size-10 items-center justify-center rounded-full bg-brand-100 text-lg">🎾</span>
                        <span class="flex flex-col">
                            <span class="text-sm font-semibold">Теннисный клуб «Сет»</span>
                            <span class="text-[0.65rem] text-neutral-500">Вы подписаны · 13,8 тыс. подписчиков</span>
                        </span>
                    </div>
                    <div class="flex flex-col gap-3 bg-neutral-50 px-3 py-3">
                        <div class="flex flex-col gap-2 rounded-xl border-2 border-brand-500 bg-white p-3">
                            <span class="text-xs font-semibold text-brand-700">Кнопка действия</span>
                            <span class="rounded-lg bg-brand-600 py-2.5 text-center text-sm font-medium text-white">Записаться</span>
                        </div>
                        <div class="flex flex-col gap-2 rounded-xl border-2 border-brand-500 bg-white p-3">
                            <span class="text-xs font-semibold text-brand-700">Меню сообщества</span>
                            <div class="grid grid-cols-3 gap-2 text-center text-[0.6rem] leading-tight">
                                @foreach (['Оставить заявку', 'Расписание', 'О клубе'] as $menuItem)
                                    <span class="flex flex-col gap-1">
                                        <span class="aspect-square rounded-lg bg-linear-to-b from-brand-50 to-brand-200"></span>
                                        {{ $menuItem }}
                                    </span>
                                @endforeach
                            </div>
                        </div>
                        <div class="flex flex-col gap-2 rounded-xl border-2 border-brand-500 bg-white p-3">
                            <span class="text-xs font-semibold text-brand-700">Пост</span>
                            <span class="text-xs text-neutral-700">Первая тренировка — в подарок. <span class="text-brand-700">Записаться →</span></span>
                        </div>
                    </div>
                </x-landing.phone>
            </x-slot:picture>
        </x-landing.feature>

        <x-landing.feature title="Формы для VK Рекламы и VK AdBlogger">
            <p>Ту же ссылку можно использовать в объявлениях VK Рекламы и в посевах через VK AdBlogger: человек нажимает на объявление и сразу попадает в форму.</p>
            <p>UTM-метки подставляются автоматически и сохраняются в каждой заявке — видно, какая кампания и какое объявление привели клиента.</p>

            <x-slot:picture>
                <x-landing.phone label="Рекламный пост в ленте ВКонтакте с кнопкой «Оставить заявку»">
                    <div class="flex flex-col gap-3 bg-neutral-50 px-3 py-3">
                        <div class="h-10 rounded-xl bg-white"></div>
                        <div class="flex flex-col gap-3 rounded-xl border border-neutral-200 bg-white p-3 shadow-sm">
                            <div class="flex items-center gap-2">
                                <span class="flex size-8 items-center justify-center rounded-full bg-brand-100 text-sm">🎾</span>
                                <span class="flex flex-col">
                                    <span class="text-xs font-semibold">Теннисный клуб «Сет»</span>
                                    <span class="text-[0.6rem] text-neutral-500">Реклама</span>
                                </span>
                            </div>
                            <span class="text-xs text-neutral-700">Именинникам дарим час игры! Оставьте заявку — подберём удобное время.</span>
                            <span class="h-32 rounded-lg" style="background: {{ $formGradient }}"></span>
                            <span class="rounded-lg bg-brand-600 py-2.5 text-center text-sm font-medium text-white">Оставить заявку</span>
                        </div>
                        <div class="h-16 rounded-xl bg-white"></div>
                    </div>
                </x-landing.phone>
            </x-slot:picture>
        </x-landing.feature>
    @endif

    <x-landing.feature title="В MAX и Telegram форма открывается в чат-боте">
        <p>Клиенту не нужно уходить из мессенджера: форма запускается как мини-приложение чат-бота. Имя подставляется из профиля, а номер телефона передаётся одним нажатием — без ручного ввода.</p>
        <p>Подключите своего чат-бота, чтобы форма открывалась под вашим названием, а бот мог написать клиенту. В MAX можно начать и с общего бота сервиса — он уже готов к работе.</p>

        <x-slot:picture>
            <x-landing.phone label="Форма в мини-приложении чат-бота: мессенджер предлагает поделиться номером телефона">
                <div class="flex items-center gap-2 border-b border-neutral-200 px-4 py-2 text-xs">
                    <span class="text-brand-600">Закрыть</span>
                    <span class="grow text-center font-semibold">Теннисный клуб «Сет»</span>
                    <span class="text-neutral-400">•••</span>
                </div>
                <div class="flex flex-col gap-3 px-4 pt-4">
                    <p class="text-base leading-tight font-semibold">Первая тренировка — в подарок</p>
                    <span class="rounded-xl border border-neutral-300 px-3 py-2.5 text-xs">Дмитрий</span>
                    <span class="rounded-xl border border-brand-600 px-3 py-2.5 text-xs text-neutral-400 ring-2 ring-brand-600/20">Телефон</span>
                </div>
                <div class="mt-auto flex flex-col gap-3 rounded-t-3xl bg-neutral-100 px-4 pt-5 pb-6 text-center">
                    <p class="text-sm font-semibold">Поделиться номером телефона?</p>
                    <p class="text-xs text-neutral-600">Бот получит ваш номер и подставит его в форму.</p>
                    <span class="rounded-xl bg-brand-600 py-3 text-sm font-medium text-white">Поделиться</span>
                    <span class="text-xs font-medium text-neutral-500">Не сейчас</span>
                </div>
            </x-landing.phone>
        </x-slot:picture>
    </x-landing.feature>

    <x-landing.feature title="Одна форма — для всех площадок">
        <p>Не нужно заводить отдельный сервис под каждую соцсеть и мессенджер. Одна и та же форма открывается в {{ $platformList }}, по прямой ссылке и на вашем сайте — заявки отовсюду попадают в один список.</p>
        <p>UTM-метки сохраняются в заявке на любой площадке, в том числе в мессенджерах, где обычные метки не работают.</p>
    </x-landing.feature>

    <section class="rounded-3xl bg-brand-600 px-5 py-10 text-white sm:px-10 md:px-16 md:py-16">
        <h2 class="text-[clamp(2.5rem,1.6rem+4.4vw,4.75rem)] leading-none font-extrabold tracking-tight">Кому подходит</h2>
        <div class="mt-8 flex max-w-3xl flex-col gap-4 text-[clamp(1.1rem,1rem+0.6vw,1.5rem)] leading-snug font-medium">
            <p>Автосалонам, фитнес-клубам, школам и курсам, автошколам, клиникам, салонам красоты — всем, кто принимает заявки на запись, консультацию или расчёт.</p>
            <p>А ещё маркетологам и агентствам: формы разных клиентов и проектов удобно вести в одном пространстве вместе с командой.</p>
        </div>
    </section>

    <x-landing.feature title="Все нужные функции уже здесь">
        <p>Настройте форму под задачу: добавляйте вопросы с вариантами ответов и картинками, запрашивайте имя, телефон, email, город и дату рождения.</p>
        <p>Заполнять легко: имя подставляется из профиля, а телефон человек передаёт одним нажатием — вводить вручную не нужно.</p>
        <p>Обложка, аватар, цветовая тема, текст кнопки и экран «Спасибо» со ссылкой настраиваются под ваш бренд. Результат виден сразу — в предпросмотре рядом с редактором.</p>

        <x-slot:picture>
            <x-landing.phone label="Пример формы: обложка, вопрос с вариантами ответа и поля для контактов">
                <div class="h-24 shrink-0" style="background: {{ $formGradient }}"></div>
                <div class="flex flex-col gap-3 px-4 pt-3 pb-5">
                    <div class="flex items-center gap-2">
                        <span class="flex size-9 items-center justify-center rounded-full bg-brand-100 text-base">🎾</span>
                        <span class="text-xs font-medium text-neutral-600">Теннисный клуб «Сет»</span>
                    </div>
                    <p class="text-base leading-tight font-semibold">Первая тренировка — в подарок</p>
                    <p class="text-xs text-neutral-600">Оставьте заявку, и мы подберём удобное время.</p>
                    <p class="text-xs font-medium text-neutral-800">Когда вам удобно играть?</p>
                    <span class="flex items-center gap-2 rounded-xl border border-neutral-900 bg-neutral-50 p-2.5 text-xs">
                        <span class="size-3.5 rounded-full border-4 border-neutral-900"></span>В будни вечером
                    </span>
                    <span class="flex items-center gap-2 rounded-xl border border-neutral-300 p-2.5 text-xs">
                        <span class="size-3.5 rounded-full border border-neutral-400"></span>В выходные
                    </span>
                    <span class="rounded-xl border border-neutral-300 px-3 py-2.5 text-xs">Дмитрий</span>
                    <span class="rounded-xl border border-neutral-300 px-3 py-2.5 text-xs text-neutral-400">+7 900 000-00-00</span>
                    <span class="rounded-xl py-3 text-center text-sm font-medium text-white" style="background: {{ $formGradient }}">Записаться</span>
                </div>
            </x-landing.phone>
        </x-slot:picture>
    </x-landing.feature>

    <x-landing.feature title="Упущенные лиды: второй шанс вернуть клиента">
        <p>Человек открыл форму, начал заполнять и не отправил? Введённые данные не пропадают: такая заявка попадает в список со статусом «Упущена».</p>
        <p>Если он успел оставить телефон или email, вы можете связаться с ним сами — пока интерес ещё не остыл.</p>

        <x-slot:picture>
            <x-landing.phone label="Список заявок: две завершённые и одна упущенная">
                <div class="border-b border-neutral-200 px-4 py-2 text-sm font-semibold">Заявки</div>
                <div class="flex flex-col gap-3 bg-neutral-50 px-3 py-3">
                    @foreach ([
                        ['Анна', '+7 912 000-00-11', 'Завершена', 'bg-green-100 text-green-800', 'vk / cpc'],
                        ['Дмитрий', '+7 900 000-00-27', 'Упущена', 'bg-amber-100 text-amber-800', 'max / post'],
                        ['Мария', '+7 921 000-00-43', 'Завершена', 'bg-green-100 text-green-800', 'site'],
                    ] as [$leadName, $leadPhone, $leadStatus, $leadBadge, $leadSource])
                        <div class="flex flex-col gap-1.5 rounded-xl border border-neutral-200 bg-white p-3 shadow-sm">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-sm font-semibold">{{ $leadName }}</span>
                                <span class="rounded-full px-2 py-0.5 text-[0.65rem] font-semibold {{ $leadBadge }}">{{ $leadStatus }}</span>
                            </div>
                            <span class="text-xs text-neutral-700">{{ $leadPhone }}</span>
                            <span class="text-[0.65rem] text-neutral-500">Источник: {{ $leadSource }}</span>
                        </div>
                    @endforeach
                </div>
            </x-landing.phone>
        </x-slot:picture>
    </x-landing.feature>

    <x-landing.feature title="Аналитика: видно, где форма теряет людей">
        <p>Просмотры, заявки, упущенные лиды и конверсия — по дням и за любой период.</p>
        <p>Воронка по шагам показывает, на каком вопросе посетители останавливаются. Уберите лишнее поле или переформулируйте вопрос — и сравните результат.</p>

        <x-slot:picture>
            <x-landing.phone label="Аналитика формы: 1240 просмотров, 310 заявок, конверсия 25 процентов и воронка по шагам">
                <div class="border-b border-neutral-200 px-4 py-2 text-sm font-semibold">Аналитика</div>
                <div class="flex flex-col gap-3 bg-neutral-50 px-3 py-3">
                    <div class="grid grid-cols-2 gap-2">
                        @foreach ([['Просмотры', '1 240'], ['Заявки', '310'], ['Упущенные', '96'], ['Конверсия', '25%']] as [$tileLabel, $tileValue])
                            <div class="rounded-xl border border-neutral-200 bg-white p-3 shadow-sm">
                                <div class="text-[0.65rem] text-neutral-500">{{ $tileLabel }}</div>
                                <div class="text-lg font-semibold">{{ $tileValue }}</div>
                            </div>
                        @endforeach
                    </div>
                    <div class="flex flex-col gap-2.5 rounded-xl border border-neutral-200 bg-white p-3 shadow-sm">
                        <div class="text-xs font-semibold">Путь по форме</div>
                        @foreach ([['Открыли форму', 'w-full'], ['Начали заполнять', 'w-3/5'], ['Указали телефон', 'w-2/5'], ['Отправили', 'w-1/4']] as [$stepLabel, $stepWidth])
                            <div class="flex flex-col gap-1">
                                <span class="text-[0.65rem] text-neutral-600">{{ $stepLabel }}</span>
                                <span class="h-2 rounded-full bg-brand-500 {{ $stepWidth }}"></span>
                            </div>
                        @endforeach
                    </div>
                </div>
            </x-landing.phone>
        </x-slot:picture>
    </x-landing.feature>

    <x-landing.feature title="Интеграции: заявки сразу в вашей CRM">
        <p>Каждая новая и каждая упущенная заявка отправляется вебхуком на ваш адрес — в CRM, сервис автоматизации или собственную систему. Админ подключает интеграцию один раз, а участники выбирают её в своих формах.</p>
        <p>По каждой отправке сохраняется журнал доставки: видно, что ушло, что ответил сервер и когда. Проблему легко найти и устранить.</p>

        <x-slot:picture>
            <x-landing.phone label="Журнал доставки вебхуков: две успешные отправки и одна с ошибкой">
                <div class="border-b border-neutral-200 px-4 py-2 text-sm font-semibold">Журнал доставки</div>
                <div class="flex flex-col gap-3 bg-neutral-50 px-3 py-3">
                    @foreach ([
                        ['lead.completed', '200', 'bg-green-100 text-green-800', '16:34, 120 мс'],
                        ['lead.missed', '200', 'bg-green-100 text-green-800', '16:35, 98 мс'],
                        ['lead.completed', '500', 'bg-red-100 text-red-800', '16:41, повтор через 1 мин'],
                    ] as [$deliveryEvent, $deliveryCode, $deliveryBadge, $deliveryNote])
                        <div class="flex flex-col gap-1.5 rounded-xl border border-neutral-200 bg-white p-3 shadow-sm">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-mono text-xs font-semibold">{{ $deliveryEvent }}</span>
                                <span class="rounded-full px-2 py-0.5 text-[0.65rem] font-semibold {{ $deliveryBadge }}">{{ $deliveryCode }}</span>
                            </div>
                            <span class="truncate font-mono text-[0.65rem] text-neutral-500">POST https://crm.example.ru/hook</span>
                            <span class="text-[0.65rem] text-neutral-500">{{ $deliveryNote }}</span>
                        </div>
                    @endforeach
                </div>
            </x-landing.phone>
        </x-slot:picture>
    </x-landing.feature>

    <x-landing.feature title="Работайте над формами всей командой">
        <p>Добавьте коллег в общее пространство: админ управляет участниками и интеграциями, остальные создают формы и разбирают заявки.</p>
        <p>Удачную форму можно скопировать одним нажатием и адаптировать под новую акцию или нового клиента.</p>
    </x-landing.feature>

    <section class="rounded-3xl bg-white px-5 py-10 sm:px-10 md:px-16 md:py-16" aria-labelledby="guides-title">
        <h2 id="guides-title" class="text-[clamp(1.75rem,1.5rem+1vw,2.25rem)] leading-tight font-semibold tracking-tight text-neutral-950">Инструкции по лид-формам</h2>
        <ul class="mt-6 grid gap-x-10 gap-y-3 text-[clamp(1rem,0.95rem+0.3vw,1.2rem)] md:grid-cols-2">
            @foreach (\App\Http\Controllers\GuideController::available() as $guideSlug => $guide)
                <li><a href="{{ route('landing.guides.show', $guideSlug) }}" class="font-medium text-brand-700 underline">{{ $guide['title'] }}</a></li>
            @endforeach
        </ul>
    </section>

    <section class="rounded-3xl bg-white px-5 py-10 sm:px-10 md:px-16 md:py-16" aria-labelledby="faq-title">
        <h2 id="faq-title" class="text-[clamp(1.75rem,1.5rem+1vw,2.25rem)] leading-tight font-semibold tracking-tight text-neutral-950">Частые вопросы</h2>
        <div class="mt-6 flex flex-col divide-y divide-neutral-200">
            @foreach ($faq as [$question, $answer])
                <details class="group py-4">
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-4 text-[clamp(1.05rem,1rem+0.3vw,1.25rem)] font-semibold text-neutral-950 [&::-webkit-details-marker]:hidden">
                        <h3>{{ $question }}</h3>
                        <span class="text-2xl leading-none font-medium text-brand-600 transition-transform group-open:rotate-45" aria-hidden="true">+</span>
                    </summary>
                    <p class="mt-3 max-w-3xl text-[clamp(1rem,0.95rem+0.3vw,1.2rem)] leading-snug font-medium text-neutral-600">{{ $answer }}</p>
                </details>
            @endforeach
        </div>
    </section>

    <section class="flex flex-col items-start gap-8 rounded-3xl bg-brand-600 px-5 py-10 text-white sm:px-10 md:px-16 md:py-16">
        <h2 class="text-[clamp(1.75rem,1.5rem+1vw,2.25rem)] leading-tight font-semibold tracking-tight text-balance">
            Готовы попробовать?<br>
            Первая форма собирается за несколько минут.
        </h2>
        <x-landing.cta :href="$registerUrl" inverted>Перейти в конструктор</x-landing.cta>
    </section>
</x-landing.layout>
