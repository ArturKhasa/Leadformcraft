@php
    $appUrl = rtrim(config('app.url'), '/');
    $plans = config('tariffs.plans');
    $periods = config('tariffs.periods');
    $longPeriodDays = array_key_last($periods);
    $longPeriodDiscount = $periods[$longPeriodDays] ?? 0;
    $paidPrices = array_filter(array_column($plans, 'price'));
    $formatPrice = fn (int $price): string => number_format($price, 0, ',', ' ');
    $title = 'Тарифы конструктора лид-форм LeadFormCraft — цены и лимиты';
    $description = 'Цены на конструктор лид-форм LeadFormCraft: бесплатный тариф для старта и платные от '.$formatPrice(min($paidPrices)).' ₽ за 30 дней. Лимиты по активным формам и заявкам на каждом тарифе.';
    $structuredData = [
        '@context' => 'https://schema.org',
        '@type' => 'SoftwareApplication',
        'name' => 'LeadFormCraft',
        'url' => route('landing'),
        'applicationCategory' => 'BusinessApplication',
        'operatingSystem' => 'Web',
        'offers' => [
            '@type' => 'AggregateOffer',
            'priceCurrency' => 'RUB',
            'lowPrice' => min(array_column($plans, 'price')),
            'highPrice' => max(array_column($plans, 'price')),
            'offerCount' => count($plans),
        ],
    ];
@endphp

<x-landing.layout :title="$title" :description="$description" :canonical="route('landing.pricing')" :structured-data="$structuredData">
    <section class="flex flex-col gap-6 py-12 md:py-16">
        <h1 class="text-[clamp(2.25rem,1.6rem+3.4vw,4rem)] leading-none font-extrabold tracking-tight text-balance text-neutral-950">Тарифы</h1>
        <p class="max-w-3xl text-[clamp(1.1rem,1rem+0.6vw,1.4rem)] leading-snug font-medium text-neutral-700">
            Все функции доступны на любом тарифе, включая бесплатный. Тарифы отличаются только числом активных форм и заявок за 30 дней.
        </p>
    </section>

    <ul class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($plans as $plan)
            <li class="flex flex-col gap-4 rounded-3xl bg-white p-6 sm:p-8">
                <h2 class="text-2xl font-semibold tracking-tight text-neutral-950">{{ $plan['name'] }}</h2>
                <p class="text-neutral-600">
                    @if ((int) $plan['price'] === 0)
                        <span class="text-3xl font-extrabold text-neutral-950">Бесплатно</span>
                    @else
                        <span class="text-3xl font-extrabold text-neutral-950">{{ $formatPrice($plan['price']) }} ₽</span> за 30 дней
                    @endif
                </p>
                <dl class="flex flex-col gap-2 font-medium text-neutral-700">
                    <div class="flex justify-between gap-4 border-t border-neutral-200 pt-2">
                        <dt>Активные формы</dt>
                        <dd class="font-semibold text-neutral-950">{{ $plan['max_forms'] ?? 'Без ограничений' }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 border-t border-neutral-200 pt-2">
                        <dt>Заявки за 30 дней</dt>
                        <dd class="text-right font-semibold text-neutral-950">{{ $plan['max_leads'] ?? 'Без ограничений' }}</dd>
                    </div>
                </dl>
            </li>
        @endforeach
    </ul>

    <section class="rounded-3xl bg-white px-5 py-10 sm:px-10 md:px-16 md:py-14">
        <div class="guide max-w-3xl">
            <h2 class="!mt-0">Как устроены тарифы</h2>
            <ul>
                <li><strong>Бесплатный тариф не ограничен по времени.</strong> На нём можно собрать форму, проверить её на своей аудитории и получить первые заявки.</li>
                <li><strong>Функции одинаковые на всех тарифах:</strong> мини-приложения соцсетей и мессенджеров, упущенные заявки, аналитика, UTM-метки, вебхуки, команда.</li>
                <li><strong>Заявки считаются по 30-дневным периодам</strong> по всему пространству — по всем формам вместе.</li>
                <li><strong>Заявки сверх лимита не пропадают:</strong> они сохраняются со скрытыми контактами и открываются при переходе на тариф выше — в пределах его лимита.</li>
                @if ($longPeriodDiscount)
                    <li><strong>При оплате на {{ $longPeriodDays }} дней — скидка {{ $longPeriodDiscount }}%.</strong></li>
                @endif
                <li><strong>Оплата по СБП</strong> в личном кабинете, в разделе «Тариф». Чек приходит на почту аккаунта.</li>
            </ul>
        </div>
    </section>

    <section class="flex flex-col items-start gap-8 rounded-3xl bg-brand-600 px-5 py-10 text-white sm:px-10 md:px-16 md:py-14">
        <h2 class="text-[clamp(1.75rem,1.5rem+1vw,2.25rem)] leading-tight font-semibold tracking-tight text-balance">Начните бесплатно — первая форма собирается за несколько минут</h2>
        <x-landing.cta :href="$appUrl.'/register'" inverted>Перейти в конструктор</x-landing.cta>
    </section>
</x-landing.layout>
