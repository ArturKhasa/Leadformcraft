<script setup>
import AppLogo from './AppLogo.vue';

defineProps({
    title: { type: String, required: true },
});
</script>

<template>
    <div class="grid min-h-screen bg-white lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]">
        <!-- Срез справа повторяет наклон монограммы -->
        <aside class="brand-panel relative hidden overflow-hidden bg-brand-600 text-white lg:block" aria-hidden="true">
            <div class="relative z-10 max-w-lg px-14 pt-16">
                <p class="text-5xl leading-[1.08] font-extrabold tracking-tight">Формы, которые собирают заявки</p>
                <p class="mt-6 max-w-md text-lg leading-relaxed text-brand-100">
                    Соберите форму из готовых блоков, отправьте ссылку клиентам и получайте заявки в одном месте.
                </p>
            </div>
            <svg viewBox="259 343 788 579" class="absolute -bottom-10 -left-12 w-[78%] text-white/10" fill="currentColor">
                <path d="M353 468 521 343 443 795H908L795 922H259Z" />
                <path d="M590 345 1047 347 956 475H685L673 542H903L831 656H655L638 763H508Z" />
            </svg>
        </aside>

        <main class="flex items-center justify-center px-6 py-12">
            <div class="w-full max-w-sm">
                <AppLogo class="text-2xl" />
                <h1 class="mt-12 mb-8 text-3xl font-extrabold tracking-tight text-neutral-950">{{ title }}</h1>
                <slot />
                <p class="mt-8 text-sm text-neutral-600">
                    <slot name="footer" />
                </p>
            </div>
        </main>
    </div>
</template>
