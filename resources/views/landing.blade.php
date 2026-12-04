@php
    $appUrl = rtrim(config('app.url'), '/');
    $registerUrl = $appUrl.'/register';
    $loginUrl = $appUrl.'/login';
    $title = 'LeadFormCraft — конструктор лид-форм для MAX и сайта';
    $description = 'Собирайте заявки через формы в мини-приложении MAX, по ссылке и на сайте. Автозаполнение контактов, упущенные лиды, аналитика по шагам и передача заявок в CRM.';
    $ogImage = route('landing').'/og.png';
    $faq = [
        ['Нужен ли свой чат-бот, чтобы открыть форму в MAX?', 'Нет. Форму можно сразу открыть через общего бота сервиса. Свой чат-бот подключают, когда хотят, чтобы мини-приложение открывалось под названием компании.'],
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
<!DOCTYPE html>
<html lang="ru">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ $title }}</title>
        <meta name="description" content="{{ $description }}">
        <link rel="canonical" href="{{ route('landing') }}">
        <meta property="og:type" content="website">
        <meta property="og:url" content="{{ route('landing') }}">
        <meta property="og:title" content="{{ $title }}">
        <meta property="og:description" content="{{ $description }}">
        <meta property="og:site_name" content="LeadFormCraft">
        <meta property="og:locale" content="ru_RU">
        <meta property="og:image" content="{{ $ogImage }}">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:title" content="{{ $title }}">
        <meta name="twitter:description" content="{{ $description }}">
        <meta name="twitter:image" content="{{ $ogImage }}">
        <meta name="robots" content="index, follow, max-image-preview:large">

        <script type="application/ld+json">{!! json_encode($structuredData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>

        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        <meta name="theme-color" content="#6b2ee5">

        @fonts
        @vite(['resources/css/app.css'])
    </head>
    <body class="bg-brand-50 text-neutral-900 antialiased">
        <header class="rounded-b-3xl bg-white">
            <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-5 sm:px-8">
                <a href="{{ route('landing') }}" class="inline-flex items-center gap-2 text-xl leading-none" aria-label="LeadFormCraft">
                    <svg viewBox="259 343 788 579" class="h-6 w-auto shrink-0 text-brand-600" fill="currentColor" aria-hidden="true">
                        <path d="M353 468 521 343 443 795H908L795 922H259Z" />
                        <path d="M590 345 1047 347 956 475H685L673 542H903L831 656H655L638 763H508Z" />
                    </svg>
                    <span class="font-extrabold tracking-tight text-neutral-950">LeadFormCraft</span>
                </a>
                <nav class="flex items-center gap-2" aria-label="Вход в сервис">
                    <a href="{{ $loginUrl }}" class="btn border-transparent">Войти</a>
                    <a href="{{ $registerUrl }}" class="btn btn-primary max-sm:hidden">Регистрация</a>
                </nav>
            </div>
        </header>

        <main class="mx-auto flex max-w-6xl flex-col gap-6 px-4 pb-6 sm:px-8">
            <section class="flex flex-col items-start gap-10 py-12 md:py-20">
                <h1 class="text-[clamp(2.5rem,1.6rem+4.4vw,4.75rem)] leading-none font-extrabold tracking-tight text-balance text-neutral-950">
                    Лид-формы для MAX и&nbsp;сайта:<br>
                    заявки, которые не&nbsp;теряются
                </h1>
                <p class="max-w-3xl text-[clamp(1.1rem,1rem+0.6vw,1.5rem)] leading-snug font-medium text-neutral-700">
                    Соберите форму в конструкторе, откройте её клиентам в мессенджере или на сайте и получайте заявки сразу в свою CRM.
                </p>
                <x-landing.cta :href="$registerUrl">Перейти в конструктор</x-landing.cta>
            </section>

            <x-landing.feature title="Форма под вашу задачу — за несколько минут">
                <p>Добавляйте вопросы с вариантами ответов и картинками, запрашивайте имя, телефон, email, город и дату рождения. Каждое поле можно сделать обязательным.</p>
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

            <x-landing.feature title="Форма открывается прямо в MAX">
                <p>Клиенту не нужно уходить из мессенджера: форма запускается как мини-приложение чат-бота. Имя подставляется из профиля, а номер телефона передаётся одним нажатием — без ручного ввода.</p>
                <p>Подключите своего чат-бота, чтобы форма открывалась под вашим названием, или начните с общего бота сервиса — он уже готов к работе.</p>

                <x-slot:picture>
                    <x-landing.phone label="Форма в мини-приложении MAX: мессенджер предлагает поделиться номером телефона">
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

            <x-landing.feature title="Одна форма — для мессенджера, сайта и рекламы">
                <p>Не нужно собирать отдельную форму под каждую площадку. Делитесь прямой ссылкой, встраивайте форму на сайт готовым кодом или открывайте её в MAX.</p>
                <p>UTM-метки из ссылки сохраняются в заявке — в том числе в MAX, где обычные метки не работают. Вы видите, какой канал и какое объявление привели клиента.</p>
            </x-landing.feature>

            <section class="rounded-3xl bg-brand-600 px-5 py-10 text-white sm:px-10 md:px-16 md:py-16">
                <h2 class="text-[clamp(2.5rem,1.6rem+4.4vw,4.75rem)] leading-none font-extrabold tracking-tight">Кому подходит</h2>
                <div class="mt-8 flex max-w-3xl flex-col gap-4 text-[clamp(1.1rem,1rem+0.6vw,1.5rem)] leading-snug font-medium">
                    <p>Автосалонам, фитнес-клубам, школам и курсам, автошколам, клиникам, салонам красоты — всем, кто принимает заявки на запись, консультацию или расчёт.</p>
                    <p>А ещё маркетологам и агентствам: формы разных клиентов и проектов удобно вести в одном пространстве вместе с командой.</p>
                </div>
            </section>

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
        </main>

        <footer class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-8 text-sm text-neutral-600 sm:px-8">
            <span>© {{ date('Y') }} LeadFormCraft</span>
            <a href="{{ $loginUrl }}" class="font-medium text-brand-700 hover:underline">Войти в сервис</a>
        </footer>
    </body>
</html>
