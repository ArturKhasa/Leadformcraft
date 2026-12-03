<script setup>
defineProps({
    /** Показывать только монограмму, без названия. */
    markOnly: { type: Boolean, default: false },
});
</script>

<template>
    <span class="inline-flex items-center gap-[0.45em] leading-none">
        <svg viewBox="259 343 788 579" class="h-[1.15em] w-auto shrink-0 text-brand-600" fill="currentColor" :aria-hidden="!markOnly" :role="markOnly ? 'img' : null" :aria-label="markOnly ? 'LeadFormCraft' : null">
            <path d="M353 468 521 343 443 795H908L795 922H259Z" />
            <path d="M590 345 1047 347 956 475H685L673 542H903L831 656H655L638 763H508Z" />
        </svg>
        <span v-if="!markOnly" class="font-extrabold tracking-tight text-neutral-950">LeadFormCraft</span>
    </span>
</template>
