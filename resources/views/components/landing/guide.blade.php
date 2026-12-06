@props(['slug', 'guide', 'guides', 'lastModified'])

@php
    $url = route('landing.guides.show', $slug);
    $organization = ['@type' => 'Organization', 'name' => 'LeadFormCraft', 'url' => route('landing')];
    $structuredData = [
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'TechArticle',
                'headline' => $guide['title'],
                'description' => $guide['description'],
                'url' => $url,
                'mainEntityOfPage' => $url,
                'inLanguage' => 'ru',
                'dateModified' => $lastModified->toAtomString(),
                'image' => route('landing').'/og.png',
                'author' => $organization,
                'publisher' => $organization,
            ],
            [
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => 'LeadFormCraft', 'item' => route('landing')],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => 'Инструкции', 'item' => route('landing.guides.index')],
                    ['@type' => 'ListItem', 'position' => 3, 'name' => $guide['title'], 'item' => $url],
                ],
            ],
        ],
    ];
@endphp

<x-landing.layout :title="$guide['metaTitle'].' — LeadFormCraft'" :description="$guide['description']" :canonical="$url" :structured-data="$structuredData" og-type="article">
    <article class="mt-6 rounded-3xl bg-white px-5 py-10 sm:px-10 md:px-16 md:py-14">
        <div class="mx-auto max-w-3xl">
            <nav class="flex flex-wrap gap-x-2 text-sm text-neutral-500" aria-label="Хлебные крошки">
                <a href="{{ route('landing') }}" class="hover:underline">LeadFormCraft</a>
                <span aria-hidden="true">/</span>
                <a href="{{ route('landing.guides.index') }}" class="hover:underline">Инструкции</a>
            </nav>
            <h1 class="mt-4 text-[clamp(2rem,1.6rem+2vw,3rem)] leading-none font-extrabold tracking-tight text-balance text-neutral-950">{{ $guide['title'] }}</h1>
            <p class="mt-4 text-sm text-neutral-500">Обновлено <time datetime="{{ $lastModified->toDateString() }}">{{ $lastModified->locale('ru')->isoFormat('D MMMM YYYY') }}</time></p>
            <div class="guide mt-6">
                {{ $slot }}
            </div>
        </div>
    </article>

    <section class="flex flex-col items-start gap-8 rounded-3xl bg-brand-600 px-5 py-10 text-white sm:px-10 md:px-16 md:py-14">
        <h2 class="text-[clamp(1.75rem,1.5rem+1vw,2.25rem)] leading-tight font-semibold tracking-tight text-balance">Соберите свою лид-форму в MAX за несколько минут</h2>
        <x-landing.cta :href="rtrim(config('app.url'), '/').'/register'" inverted>Перейти в конструктор</x-landing.cta>
    </section>

    <section class="rounded-3xl bg-white px-5 py-10 sm:px-10 md:px-16 md:py-14" aria-labelledby="more-guides-title">
        <h2 id="more-guides-title" class="text-2xl font-semibold tracking-tight text-neutral-950">Другие инструкции</h2>
        <ul class="mt-5 flex flex-col gap-3 text-[1.05rem]">
            @foreach ($guides as $otherSlug => $other)
                @continue($otherSlug === $slug)
                <li><a href="{{ route('landing.guides.show', $otherSlug) }}" class="font-medium text-brand-700 underline">{{ $other['title'] }}</a></li>
            @endforeach
        </ul>
    </section>
</x-landing.layout>
