<script setup>
import { onMounted, reactive, ref } from 'vue';
import api from '../../api';
import { errorMessage, formatDateTime } from '../../lib/format';

const props = defineProps({
    form: { type: Object, required: true },
});

const leadsUrl = `/forms/${props.form.id}/leads`;

const STATUSES = [
    { code: 'all', label: 'Все' },
    { code: 'completed', label: 'Отправленные' },
    { code: 'missed', label: 'Упущенные' },
    { code: 'opened', label: 'Открыли и ушли' },
];

const NETWORKS = { max: 'MAX', telegram: 'Telegram', vk: 'ВКонтакте', ok: 'Одноклассники' };

/** Подпись и цвет состояния заявки. */
function statusBadge(lead) {
    if (lead.status === 'completed') {
        return { label: 'Отправлена', class: 'bg-green-100 text-green-800' };
    }

    return lead.started ? { label: 'Упущена', class: 'bg-amber-100 text-amber-800' } : { label: 'Открыл и ушёл', class: 'bg-neutral-200 text-neutral-700' };
}

/** Где остановился тот, кто не отправил форму. */
function stopText(lead) {
    if (lead.status === 'completed') {
        return '';
    }
    if (!lead.started) {
        return `Открыл форму в ${NETWORKS[lead.social?.network] ?? 'мини-приложении'} и ничего не ввёл.`;
    }

    return lead.stoppedAt ? `Остановился на поле «${lead.stoppedAt.label}».` : 'Заполнил все поля, но не отправил.';
}

const filters = reactive({ status: 'all', search: '', from: '', to: '', page: 1 });
const selected = reactive({});
const options = ref([]);
const leads = ref([]);
const total = ref(0);
const lastPage = ref(1);
const loading = ref(true);
const message = ref('');

let searchTimer = null;

onMounted(async () => {
    try {
        options.value = (await api.get(`${leadsUrl}/filters`)).data.filters.filter((filter) => filter.items.length);
    } catch {
        options.value = [];
    }
    await load();
});

async function load() {
    loading.value = true;
    message.value = '';

    const params = { status: filters.status, page: filters.page };
    for (const key of ['search', 'from', 'to']) {
        if (filters[key]) {
            params[key] = filters[key];
        }
    }
    for (const [type, value] of Object.entries(selected)) {
        if (value) {
            params[type] = [value];
        }
    }

    try {
        const { data } = await api.get(leadsUrl, { params });
        leads.value = data.data;
        total.value = data.meta.total;
        lastPage.value = data.meta.last_page;
    } catch (error) {
        message.value = errorMessage(error, 'Не удалось загрузить заявки.');
    } finally {
        loading.value = false;
    }
}

function reload() {
    filters.page = 1;
    load();
}

function onSearch() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(reload, 300);
}

function changePage(shift) {
    filters.page += shift;
    load();
}

async function remove(lead) {
    if (!confirm('Удалить заявку? Это действие нельзя отменить.')) {
        return;
    }

    try {
        await api.delete(`${leadsUrl}/${lead.id}`);
        await load();
    } catch (error) {
        message.value = errorMessage(error);
    }
}

function answerText(answer) {
    if (answer.type !== 'ListOptions') {
        return answer.value;
    }

    return [...answer.options.map((option) => option.label), answer.freeText].filter(Boolean).join(', ');
}

function utmText(lead) {
    return Object.entries(lead.utm)
        .filter(([, value]) => value)
        .map(([key, value]) => `${key}: ${value}`)
        .join(' · ');
}
</script>

<template>
    <div class="flex flex-col gap-4">
        <div class="flex flex-wrap items-end gap-3">
            <div class="flex max-w-full overflow-x-auto rounded-md border border-neutral-300 bg-white p-0.5 text-sm" role="tablist" aria-label="Тип заявок">
                <button
                    v-for="status in STATUSES"
                    :key="status.code"
                    type="button"
                    role="tab"
                    :aria-selected="filters.status === status.code"
                    class="rounded px-3 py-1.5"
                    :class="filters.status === status.code ? 'bg-brand-600 text-white' : 'text-neutral-700 hover:bg-neutral-100'"
                    @click="((filters.status = status.code), reload())"
                >
                    {{ status.label }}
                </button>
            </div>
            <input v-model="filters.search" type="search" placeholder="Имя, телефон или почта" aria-label="Поиск по заявкам" class="input max-w-xs" @input="onSearch" />
            <label class="text-sm text-neutral-600">
                С
                <input v-model="filters.from" type="date" class="input mt-1 w-auto" @change="reload" />
            </label>
            <label class="text-sm text-neutral-600">
                По
                <input v-model="filters.to" type="date" class="input mt-1 w-auto" @change="reload" />
            </label>
            <label v-for="filter in options" :key="filter.type" class="text-sm text-neutral-600">
                {{ filter.title }}
                <select v-model="selected[filter.type]" class="input mt-1 w-auto" @change="reload">
                    <option :value="undefined">Все</option>
                    <option v-for="item in filter.items" :key="item" :value="item">{{ item }}</option>
                </select>
            </label>
        </div>

        <p v-if="message" role="alert" class="rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">{{ message }}</p>
        <p class="text-sm text-neutral-500" role="status">{{ loading ? 'Загрузка…' : `Найдено заявок: ${total}` }}</p>

        <div v-if="!loading && !leads.length" class="card p-10 text-center text-neutral-600">
            {{ filters.status === 'opened' ? 'Здесь появятся те, кто открыл форму в мини-приложении соцсети и ничего не ввёл.' : 'Заявок пока нет.' }}
        </div>

        <ul class="flex flex-col gap-3">
            <li v-for="lead in leads" :key="lead.id" class="card p-4">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <span class="rounded-full px-2 py-0.5 text-xs font-medium" :class="statusBadge(lead).class">{{ statusBadge(lead).label }}</span>
                    <span v-if="lead.isLocked" class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800">Сверх лимита</span>
                    <span class="font-medium text-neutral-900">{{ lead.isLocked ? 'Контакты скрыты' : lead.name || 'Без имени' }}</span>
                    <a v-if="lead.phone" :href="`tel:${lead.phone}`" class="text-sm text-brand-700 underline">{{ lead.phone }}</a>
                    <a v-if="lead.email" :href="`mailto:${lead.email}`" class="text-sm text-brand-700 underline">{{ lead.email }}</a>
                    <component
                        :is="lead.social.profileUrl ? 'a' : 'span'"
                        v-if="lead.social"
                        :href="lead.social.profileUrl"
                        target="_blank"
                        rel="noopener"
                        class="rounded-full bg-brand-50 px-2 py-0.5 text-xs font-medium text-brand-800"
                        :class="lead.social.profileUrl ? 'underline' : ''"
                        :title="`ID пользователя: ${lead.social.userId}`"
                    >
                        {{ NETWORKS[lead.social.network] ?? lead.social.network }}<template v-if="lead.social.name">: {{ lead.social.name }}</template>
                    </component>
                    <span class="ml-auto text-sm text-neutral-500">{{ formatDateTime(lead.completedAt ?? lead.createdAt) }}</span>
                    <button type="button" class="btn btn-danger px-2" :aria-label="`Удалить заявку ${lead.name || ''}`" @click="remove(lead)">✕</button>
                </div>

                <p v-if="lead.isLocked" class="mt-3 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">
                    Заявка пришла, когда лимит тарифа был исчерпан: контакты скрыты, в CRM она не отправлена.
                    <RouterLink :to="{ name: 'tariff' }" class="font-medium underline">Повысьте тариф</RouterLink>, чтобы открыть её.
                </p>
                <p v-else-if="stopText(lead)" class="mt-3 text-sm font-medium text-neutral-800">{{ stopText(lead) }}</p>

                <dl v-if="lead.answers.length" class="mt-3 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                    <div v-for="answer in lead.answers" :key="answer.blockId" class="flex gap-2">
                        <dt class="shrink-0 text-neutral-500">{{ answer.label }}:</dt>
                        <dd class="min-w-0 break-words text-neutral-900">{{ answerText(answer) }}</dd>
                    </div>
                </dl>

                <p class="mt-3 text-xs text-neutral-500">
                    Источник: {{ lead.source ?? '—' }}
                    <template v-if="utmText(lead)"> · {{ utmText(lead) }}</template>
                    <template v-if="lead.platform"> · {{ lead.platform }}, {{ lead.os }}, {{ lead.browser }}</template>
                </p>
            </li>
        </ul>

        <nav v-if="lastPage > 1" class="flex items-center justify-center gap-3 text-sm" aria-label="Страницы заявок">
            <button type="button" class="btn" :disabled="filters.page <= 1" @click="changePage(-1)">Назад</button>
            <span class="text-neutral-600">{{ filters.page }} из {{ lastPage }}</span>
            <button type="button" class="btn" :disabled="filters.page >= lastPage" @click="changePage(1)">Вперёд</button>
        </nav>
    </div>
</template>
