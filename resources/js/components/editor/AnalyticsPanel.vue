<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import api from '../../api';
import { errorMessage } from '../../lib/format';

const props = defineProps({
    form: { type: Object, required: true },
});

const range = reactive({ from: '', to: '' });
const report = ref(null);
const loading = ref(true);
const message = ref('');

const dayLabel = new Intl.DateTimeFormat('ru', { day: 'numeric', month: 'short', timeZone: 'UTC' });

const maxPerDay = computed(() => Math.max(1, ...(report.value?.days ?? []).map((day) => Math.max(day.views, day.leads))));
const filledBreakdowns = computed(() => (report.value?.breakdowns ?? []).filter((breakdown) => breakdown.items.length));

const TILES = [
    { key: 'views', label: 'Просмотры' },
    { key: 'leads', label: 'Заявки' },
    { key: 'missed', label: 'Упущенные' },
    { key: 'conversion', label: 'Конверсия', suffix: '%' },
];

onMounted(load);

async function load() {
    loading.value = true;
    message.value = '';

    try {
        const params = {};
        if (range.from) params.from = range.from;
        if (range.to) params.to = range.to;

        report.value = (await api.get(`/forms/${props.form.id}/analytics`, { params })).data;
        range.from = report.value.from;
        range.to = report.value.to;
    } catch (error) {
        message.value = errorMessage(error, 'Не удалось загрузить аналитику.');
    } finally {
        loading.value = false;
    }
}

function height(value) {
    return `${Math.round((value / maxPerDay.value) * 100)}%`;
}

function share(item, breakdown) {
    return `${Math.round((item.count / Math.max(...breakdown.items.map((entry) => entry.count))) * 100)}%`;
}
</script>

<template>
    <div class="flex flex-col gap-6">
        <div class="flex flex-wrap items-end gap-3">
            <label class="text-sm text-neutral-600">
                С
                <input v-model="range.from" type="date" :max="range.to || null" class="input mt-1 w-auto" @change="load" />
            </label>
            <label class="text-sm text-neutral-600">
                По
                <input v-model="range.to" type="date" :min="range.from || null" class="input mt-1 w-auto" @change="load" />
            </label>
            <span v-if="loading" class="pb-2 text-sm text-neutral-500" role="status">Загрузка…</span>
        </div>

        <p v-if="message" role="alert" class="rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">{{ message }}</p>

        <template v-if="report">
            <dl class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <div v-for="tile in TILES" :key="tile.key" class="card p-4">
                    <dt class="text-sm text-neutral-500">{{ tile.label }}</dt>
                    <dd class="mt-1 text-2xl font-semibold text-neutral-900">{{ report.totals[tile.key] }}{{ tile.suffix ?? '' }}</dd>
                </div>
            </dl>

            <section class="card p-5" aria-labelledby="chart-title">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="chart-title" class="text-base font-semibold text-neutral-900">Просмотры и заявки по дням</h2>
                    <ul class="flex gap-4 text-sm text-neutral-600">
                        <li class="flex items-center gap-2"><span class="size-3 rounded-sm bg-neutral-300" />Просмотры</li>
                        <li class="flex items-center gap-2"><span class="size-3 rounded-sm bg-neutral-900" />Заявки</li>
                    </ul>
                </div>
                <div class="mt-4 overflow-x-auto">
                    <ol class="flex h-48 min-w-full items-end gap-1" :style="{ width: `${report.days.length * 1.75}rem` }">
                        <li
                            v-for="day in report.days"
                            :key="day.date"
                            class="group relative flex h-full flex-1 items-end justify-center gap-0.5"
                            tabindex="0"
                            :aria-label="`${dayLabel.format(new Date(day.date))}: просмотров ${day.views}, заявок ${day.leads}, упущенных ${day.missed}`"
                        >
                            <span class="w-1/2 max-w-3 rounded-t-sm bg-neutral-300" :style="{ height: height(day.views) }" />
                            <span class="w-1/2 max-w-3 rounded-t-sm bg-neutral-900" :style="{ height: height(day.leads) }" />
                            <span
                                class="pointer-events-none absolute bottom-full z-10 mb-1 hidden whitespace-nowrap rounded bg-neutral-900 px-2 py-1 text-xs text-white group-hover:block group-focus:block"
                            >
                                {{ dayLabel.format(new Date(day.date)) }} · {{ day.views }} / {{ day.leads }}
                            </span>
                        </li>
                    </ol>
                    <div class="mt-1 flex justify-between text-xs text-neutral-500">
                        <span>{{ dayLabel.format(new Date(report.from)) }}</span>
                        <span>{{ dayLabel.format(new Date(report.to)) }}</span>
                    </div>
                </div>
            </section>

            <p v-if="!filledBreakdowns.length" class="text-sm text-neutral-500">Разбивка по источникам и устройствам появится после первых заявок.</p>

            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <section v-for="breakdown in filledBreakdowns" :key="breakdown.type" class="card p-5">
                    <h2 class="text-base font-semibold text-neutral-900">{{ breakdown.title }}</h2>
                    <ul class="mt-3 flex flex-col gap-2 text-sm">
                        <li v-for="item in breakdown.items" :key="item.value">
                            <div class="flex justify-between gap-3">
                                <span class="min-w-0 truncate text-neutral-700">{{ item.value }}</span>
                                <span class="font-medium text-neutral-900">{{ item.count }}</span>
                            </div>
                            <div class="mt-1 h-1.5 rounded-full bg-neutral-100">
                                <div class="h-full rounded-full bg-neutral-900" :style="{ width: share(item, breakdown) }" />
                            </div>
                        </li>
                    </ul>
                </section>
            </div>
        </template>
    </div>
</template>
