@props(['title', 'description', 'canonical', 'structuredData', 'ogType' => 'website'])

@php
    $appUrl = rtrim(config('app.url'), '/');
    $ogImage = route('landing').'/og.png';
    // Счётчик только в production: локальные и тестовые открытия не должны попадать в статистику.
    $metrikaId = app()->isProduction() ? (int) config('services.yandex_metrika.counter_id') : 0;
@endphp
<!DOCTYPE html>
<html lang="ru">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ $title }}</title>
        <meta name="description" content="{{ $description }}">
        <link rel="canonical" href="{{ $canonical }}">
        <meta property="og:type" content="{{ $ogType }}">
        <meta property="og:url" content="{{ $canonical }}">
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

        @if ($metrikaId)
            <script>
                (function(m,e,t,r,i,k,a){
                    m[i]=m[i]||function(){(m[i].a=m[i].a||[]).push(arguments)};
                    m[i].l=1*new Date();
                    for (var j = 0; j < document.scripts.length; j++) {if (document.scripts[j].src === r) { return; }}
                    k=e.createElement(t),a=e.getElementsByTagName(t)[0],k.async=1,k.src=r,a.parentNode.insertBefore(k,a)
                })(window, document,'script','https://mc.yandex.ru/metrika/tag.js?id={{ $metrikaId }}', 'ym');

                ym({{ $metrikaId }}, 'init', {ssr:true, webvisor:true, clickmap:true, ecommerce:"dataLayer", referrer: document.referrer, url: location.href, accurateTrackBounce:true, trackLinks:true});
            </script>
        @endif
    </head>
    <body class="bg-brand-50 text-neutral-900 antialiased">
        @if ($metrikaId)
            <noscript><div><img src="https://mc.yandex.ru/watch/{{ $metrikaId }}" style="position:absolute; left:-9999px;" alt=""></div></noscript>
        @endif
        <header class="rounded-b-3xl bg-white">
            <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-5 sm:px-8">
                <a href="{{ route('landing') }}" class="inline-flex items-center gap-2 text-xl leading-none" aria-label="LeadFormCraft — на главную">
                    <svg viewBox="259 343 788 579" class="h-6 w-auto shrink-0 text-brand-600" fill="currentColor" aria-hidden="true">
                        <path d="M353 468 521 343 443 795H908L795 922H259Z" />
                        <path d="M590 345 1047 347 956 475H685L673 542H903L831 656H655L638 763H508Z" />
                    </svg>
                    <span class="font-extrabold tracking-tight text-neutral-950 max-sm:hidden">LeadFormCraft</span>
                </a>
                <nav class="flex items-center gap-2" aria-label="Основная навигация">
                    <a href="{{ route('landing.pricing') }}" class="btn border-transparent">Тарифы</a>
                    <a href="{{ route('landing.guides.index') }}" class="btn border-transparent">Инструкции</a>
                    <a href="{{ $appUrl }}/login" class="btn border-transparent max-sm:hidden">Войти</a>
                    <a href="{{ $appUrl }}/register" class="btn btn-primary max-sm:hidden">Регистрация</a>
                </nav>
            </div>
        </header>

        <main class="mx-auto flex max-w-6xl flex-col gap-6 px-4 pb-6 sm:px-8">
            {{ $slot }}
        </main>

        <footer class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-8 text-sm text-neutral-600 sm:px-8">
            <span>© {{ date('Y') }} LeadFormCraft</span>
            <nav class="flex flex-wrap gap-x-5 gap-y-2" aria-label="Ссылки в подвале">
                <a href="{{ route('landing.pricing') }}" class="font-medium text-brand-700 hover:underline">Тарифы</a>
                <a href="{{ route('landing.guides.index') }}" class="font-medium text-brand-700 hover:underline">Инструкции</a>
                <a href="{{ $appUrl }}/login" class="font-medium text-brand-700 hover:underline">Войти в сервис</a>
            </nav>
        </footer>

        {{-- Рекламные метки из адреса лендинга дописываются к ссылкам в сервис: регистрация сохранит их в аккаунте --}}
        <script>
            (function () {
                var keys = ['utm_source', 'utm_medium', 'utm_campaign', 'yclid'];
                var params = new URLSearchParams(location.search);
                var fresh = {};
                var utm = {};

                keys.forEach(function (key) {
                    var value = params.get(key);
                    if (value) { fresh[key] = value.slice(0, 255); }
                });

                try {
                    if (Object.keys(fresh).length) {
                        localStorage.setItem('utm', JSON.stringify(fresh));
                    }
                    utm = JSON.parse(localStorage.getItem('utm') || '{}') || {};
                } catch (error) {
                    utm = fresh;
                }

                document.querySelectorAll('a[href^=@json($appUrl.'/')]').forEach(function (link) {
                    var url = new URL(link.href);
                    keys.forEach(function (key) {
                        if (typeof utm[key] === 'string' && utm[key]) { url.searchParams.set(key, utm[key]); }
                    });
                    link.href = url.toString();
                });
            })();
        </script>
    </body>
</html>
