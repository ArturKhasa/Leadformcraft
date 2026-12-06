@php
    $title = 'Инструкции по лид-формам: ВКонтакте, MAX, Telegram, сайт — LeadFormCraft';
    $description = 'Пошаговые инструкции: что такое лид-форма, как сделать её в соцсети, мессенджере и на сайте, как отслеживать рекламу по UTM-меткам и передавать заявки в CRM.';
    $structuredData = [
        '@context' => 'https://schema.org',
        '@type' => 'CollectionPage',
        'name' => $title,
        'description' => $description,
        'url' => route('landing.guides.index'),
        'inLanguage' => 'ru',
        'hasPart' => collect($guides)->map(fn (array $guide, string $slug): array => [
            '@type' => 'TechArticle',
            'headline' => $guide['title'],
            'url' => route('landing.guides.show', $slug),
        ])->values()->all(),
    ];
@endphp

<x-landing.layout :title="$title" :description="$description" :canonical="route('landing.guides.index')" :structured-data="$structuredData">
    <section class="flex flex-col gap-6 py-12 md:py-16">
        <h1 class="text-[clamp(2.25rem,1.6rem+3.4vw,4rem)] leading-none font-extrabold tracking-tight text-balance text-neutral-950">Инструкции по лид-формам</h1>
        <p class="max-w-3xl text-[clamp(1.1rem,1rem+0.6vw,1.4rem)] leading-snug font-medium text-neutral-700">
            Коротко и по шагам: от первой формы в соцсети, мессенджере или на сайте до заявок в вашей CRM.
        </p>
    </section>

    <ul class="grid gap-6 md:grid-cols-2">
        @foreach ($guides as $slug => $guide)
            <li class="flex">
                <a href="{{ route('landing.guides.show', $slug) }}" class="group flex grow flex-col gap-3 rounded-3xl bg-white p-6 transition-shadow hover:shadow-lg sm:p-8">
                    <h2 class="text-2xl leading-tight font-semibold tracking-tight text-neutral-950 group-hover:text-brand-700">{{ $guide['title'] }}</h2>
                    <p class="font-medium text-neutral-600">{{ $guide['description'] }}</p>
                    <span class="mt-auto pt-2 font-semibold text-brand-700">Читать →</span>
                </a>
            </li>
        @endforeach
    </ul>
</x-landing.layout>
