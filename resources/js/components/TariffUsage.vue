<script setup>
import { computed } from 'vue';

const props = defineProps({
    label: { type: String, required: true },
    used: { type: Number, required: true },
    // null — тариф без ограничения
    limit: { type: Number, default: null },
    hint: { type: String, default: '' },
});

const percent = computed(() => (props.limit === null ? 0 : Math.min(Math.round((props.used / Math.max(props.limit, 1)) * 100), 100)));
const isFull = computed(() => props.limit !== null && props.used >= props.limit);
</script>

<template>
    <div>
        <div class="flex items-baseline justify-between gap-3 text-sm">
            <span class="text-neutral-600">{{ label }}</span>
            <span class="font-medium tabular-nums" :class="isFull ? 'text-red-700' : 'text-neutral-900'">
                {{ used }} из {{ limit ?? '∞' }}<template v-if="isFull"> — лимит исчерпан</template>
            </span>
        </div>
        <div
            v-if="limit !== null"
            class="mt-1.5 h-2 overflow-hidden rounded-full bg-neutral-200"
            role="progressbar"
            :aria-label="label"
            :aria-valuenow="used"
            aria-valuemin="0"
            :aria-valuemax="limit"
        >
            <div class="h-full rounded-full" :class="isFull ? 'bg-red-600' : percent >= 80 ? 'bg-amber-500' : 'bg-brand-600'" :style="{ width: `${percent}%` }" />
        </div>
        <p v-if="hint" class="mt-1 text-xs text-neutral-500">{{ hint }}</p>
    </div>
</template>
