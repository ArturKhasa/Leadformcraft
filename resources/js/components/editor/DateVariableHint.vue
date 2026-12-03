<script setup>
import { ref } from 'vue';
import { renderTemplate } from '../../lib/template';

// Пример «завтрашней» даты: текст сам остаётся актуальным каждый день.
const EXAMPLE = '{{ now | date_modify: "+1 day" | date: "D MMMM" }}';
const result = renderTemplate(EXAMPLE);
const copied = ref(false);

async function copy() {
    try {
        await navigator.clipboard.writeText(EXAMPLE);
        copied.value = true;
        setTimeout(() => (copied.value = false), 2000);
    } catch {
        copied.value = false;
    }
}
</script>

<template>
    <details class="text-xs text-neutral-600">
        <summary class="cursor-pointer rounded-sm text-neutral-500 hover:text-neutral-800">Как вставить дату, которая обновляется сама</summary>
        <div class="mt-2 flex flex-col gap-2 rounded-md bg-neutral-50 p-3">
            <p>Вставьте в текст выражение — посетитель увидит дату, посчитанную от дня открытия формы. Сейчас это «{{ result }}».</p>
            <div class="flex items-center gap-2">
                <code class="min-w-0 flex-1 overflow-x-auto rounded bg-white px-2 py-1.5 whitespace-nowrap ring-1 ring-neutral-200">{{ EXAMPLE }}</code>
                <button type="button" class="btn shrink-0 px-2 py-1 text-xs" @click="copy">{{ copied ? 'Скопировано' : 'Копировать' }}</button>
            </div>
            <p>
                Сдвиг: <code>+1 day</code>, <code>+3 days</code>, <code>+1 week</code>, <code>+1 month</code>, <code>-2 hours</code>. Формат:
                <code>D MMMM YYYY</code> — 4 декабря 2026, <code>DD.MM.YYYY</code> — 04.12.2026, <code>dddd</code> — день недели, <code>HH:mm</code> — время.
            </p>
        </div>
    </details>
</template>
