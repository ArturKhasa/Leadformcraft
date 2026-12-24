<script setup>
import { onMounted, reactive, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import api from '../api';
import { isAdmin } from '../auth';
import AiCloneDialog from '../components/AiCloneDialog.vue';
import AppLayout from '../layouts/AppLayout.vue';
import { imageUrl, themeGradient } from '../lib/constants';
import { errorMessage, formatDate, plural } from '../lib/format';

const router = useRouter();

const filters = reactive({ status: 'active', search: '', sort: 'created', owner: 'all', page: 1 });
const forms = ref([]);
const totals = ref({ active: 0, archive: 0 });
const lastPage = ref(1);
const loading = ref(true);
const creating = ref(false);
const copying = ref(null);
const message = ref('');
const tariff = ref(null);
const aiCloneDialog = ref(null);
// Клонирование с ИИ: включено ли и сколько попыток осталось на сегодня.
const aiQuota = ref(null);

let searchTimer = null;

async function load() {
    loading.value = true;
    message.value = '';

    try {
        const { data } = await api.get('/forms', { params: { ...filters, search: filters.search || undefined } });
        forms.value = data.data;
        totals.value = data.totals;
        lastPage.value = data.meta.last_page;
        loadTariff();
    } catch (error) {
        message.value = errorMessage(error, 'Не удалось загрузить формы.');
    } finally {
        loading.value = false;
    }
}

// Расход тарифа обновляется вместе со списком: число активных форм меняется при создании, копии и архиве.
async function loadTariff() {
    try {
        tariff.value = (await api.get('/workspace/tariff')).data;
    } catch {
        tariff.value = null;
    }
}

async function loadAiQuota() {
    try {
        aiQuota.value = (await api.get('/ai-clone')).data;
    } catch {
        // Без нейросети список форм работает как обычно.
    }
}

onMounted(() => {
    load();
    loadAiQuota();
});

watch(
    () => [filters.status, filters.sort, filters.owner],
    () => {
        filters.page = 1;
        load();
    },
);

watch(() => filters.page, load);

function onSearch() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        filters.page = 1;
        load();
    }, 300);
}

async function createForm() {
    creating.value = true;
    message.value = '';

    try {
        const { data } = await api.post('/forms');
        const tab = await offerIntegration(data.data.id);
        router.push({ name: 'form', params: { id: data.data.id }, query: tab ? { tab } : {} });
    } catch (error) {
        message.value = errorMessage(error, 'Не удалось создать форму.');
    } finally {
        creating.value = false;
    }
}

// Новая форма не получает интеграцию пространства сама, и без вопроса заявки молча не доходили бы до CRM.
// Возвращает вкладку, на которой форму нужно открыть, если интеграцию осталось выбрать вручную.
async function offerIntegration(formId) {
    const webhookUrl = `/forms/${formId}/webhook`;
    let settings;

    try {
        settings = (await api.get(webhookUrl)).data;
    } catch {
        return null;
    }

    if (settings.integrationId || !settings.integrations.length) {
        return null;
    }

    if (settings.integrations.length > 1) {
        return confirm('В пространстве несколько интеграций с CRM. Выбрать, куда отправлять заявки этой формы?') ? 'webhook' : null;
    }

    const [integration] = settings.integrations;

    if (!confirm(`Отправлять заявки этой формы в интеграцию «${integration.name}»?`)) {
        return null;
    }

    try {
        await api.put(webhookUrl, { url: settings.url, onCompleted: settings.onCompleted, onMissed: settings.onMissed, integrationId: integration.id });
    } catch {
        // Согласие не сохранилось — открываем настройки отправки, чтобы это было видно.
        return 'webhook';
    }

    return null;
}

async function duplicate(form) {
    if (copying.value) {
        return;
    }

    copying.value = form.id;
    message.value = '';

    try {
        const { data } = await api.post(`/forms/${form.id}/duplicate`);
        router.push({ name: 'form', params: { id: data.data.id } });
    } catch (error) {
        message.value = errorMessage(error, 'Не удалось скопировать форму.');
    } finally {
        copying.value = null;
    }
}

async function setStatus(form, status) {
    try {
        await api.patch(`/forms/${form.id}`, { status });
        await load();
    } catch (error) {
        message.value = errorMessage(error);
    }
}

async function remove(form) {
    if (!confirm(`Удалить форму «${form.name}» вместе со всеми заявками? Это действие нельзя отменить.`)) {
        return;
    }

    try {
        await api.delete(`/forms/${form.id}`);
        await load();
    } catch (error) {
        message.value = errorMessage(error);
    }
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h1 class="text-3xl font-extrabold tracking-tight text-neutral-950">Лид-формы</h1>
            <button type="button" class="btn btn-primary" :disabled="creating" @click="createForm">
                {{ creating ? 'Создаём…' : 'Создать форму' }}
            </button>
        </div>

        <p v-if="tariff" class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-neutral-600">
            <span>Тариф «{{ tariff.plan.name }}»</span>
            <span :class="tariff.plan.maxForms !== null && tariff.usage.forms >= tariff.plan.maxForms ? 'font-medium text-red-700' : ''">
                Активные формы: {{ tariff.usage.forms }} из {{ tariff.plan.maxForms ?? '∞' }}
            </span>
            <span :class="tariff.plan.maxLeads !== null && tariff.usage.leads >= tariff.plan.maxLeads ? 'font-medium text-red-700' : ''">
                Заявки за 30 дней: {{ tariff.usage.leads }} из {{ tariff.plan.maxLeads ?? '∞' }}
            </span>
            <span v-if="tariff.usage.lockedLeads" class="font-medium text-red-700">
                {{ plural(tariff.usage.lockedLeads, 'заявка скрыта', 'заявки скрыты', 'заявок скрыто') }} — лимит исчерпан
            </span>
            <RouterLink :to="{ name: 'tariff' }" class="font-medium text-brand-700 underline">{{ tariff.plan.isFree ? 'Повысить тариф' : 'Управлять тарифом' }}</RouterLink>
        </p>

        <div class="mt-6 flex flex-wrap items-center gap-3">
            <div class="flex rounded-md border border-neutral-300 bg-white p-0.5 text-sm" role="tablist" aria-label="Статус форм">
                <button
                    v-for="option in [
                        { code: 'active', label: 'Активные' },
                        { code: 'archive', label: 'Архив' },
                    ]"
                    :key="option.code"
                    type="button"
                    role="tab"
                    :aria-selected="filters.status === option.code"
                    class="rounded px-3 py-1.5"
                    :class="filters.status === option.code ? 'bg-brand-600 text-white' : 'text-neutral-700 hover:bg-neutral-100'"
                    @click="filters.status = option.code"
                >
                    {{ option.label }} · {{ totals[option.code] }}
                </button>
            </div>
            <input v-model="filters.search" type="search" placeholder="Поиск по названию" aria-label="Поиск по названию" class="input max-w-xs" @input="onSearch" />
            <select v-if="isAdmin" v-model="filters.owner" aria-label="Чьи формы" class="input w-auto">
                <option value="all">Все формы пространства</option>
                <option value="mine">Только мои</option>
            </select>
            <select v-model="filters.sort" aria-label="Сортировка" class="input w-auto">
                <option value="created">Сначала новые</option>
                <option value="updated">Недавно изменённые</option>
                <option value="name">По названию</option>
            </select>
        </div>

        <p v-if="message" role="alert" class="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">{{ message }}</p>

        <p v-if="loading && !forms.length" class="mt-10 text-neutral-500" role="status">Загрузка…</p>

        <div v-else-if="!forms.length" class="card mt-6 p-10 text-center">
            <p class="text-neutral-700">{{ filters.search ? 'Ничего не найдено.' : filters.status === 'active' ? 'У вас пока нет форм.' : 'Архив пуст.' }}</p>
            <button v-if="filters.status === 'active' && !filters.search" type="button" class="btn btn-primary mt-4" :disabled="creating" @click="createForm">
                Создать первую форму
            </button>
        </div>

        <ul v-else class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <li v-for="form in forms" :key="form.id" class="card flex flex-col overflow-hidden">
                <RouterLink :to="{ name: 'form', params: { id: form.id } }" class="block">
                    <div
                        class="h-20 bg-cover bg-center"
                        :style="form.coverImageId ? { backgroundImage: `url(${imageUrl(form.coverImageId)})` } : { background: themeGradient(form.theme) }"
                    />
                    <div class="p-4">
                        <h2 class="truncate font-semibold text-neutral-900">{{ form.name }}</h2>
                        <p class="mt-1 text-sm text-neutral-500">Создана {{ formatDate(form.createdAt) }}</p>
                        <p v-if="!form.isOwn && form.owner" class="mt-1 truncate text-sm text-neutral-500">Автор: {{ form.owner.email }}</p>
                        <dl class="mt-3 flex gap-6 text-sm">
                            <div>
                                <dt class="text-neutral-500">Просмотры</dt>
                                <dd class="font-medium text-neutral-900">{{ form.viewsCount }}</dd>
                            </div>
                            <div>
                                <dt class="text-neutral-500">Заявки</dt>
                                <dd class="font-medium text-neutral-900">{{ form.leadsCount }}</dd>
                            </div>
                        </dl>
                    </div>
                </RouterLink>
                <div class="mt-auto flex flex-col gap-2 border-t border-neutral-200 p-3">
                    <button
                        v-if="aiQuota?.enabled"
                        type="button"
                        class="btn btn-ai w-full"
                        aria-haspopup="dialog"
                        :aria-label="`Клонировать форму «${form.name}» с ИИ`"
                        @click="aiCloneDialog.open(form)"
                    >
                        <svg viewBox="0 0 24 24" class="size-4 shrink-0" fill="currentColor" aria-hidden="true">
                            <path d="M9.5 2.5 11.6 8a2 2 0 0 0 1.2 1.2l5.5 2.1-5.5 2.1a2 2 0 0 0-1.2 1.2L9.5 20l-2.1-5.4a2 2 0 0 0-1.2-1.2L.8 11.3l5.4-2.1A2 2 0 0 0 7.4 8l2.1-5.5ZM19 1l.9 2.4a1 1 0 0 0 .6.6L23 5l-2.5.9a1 1 0 0 0-.6.6L19 9l-.9-2.5a1 1 0 0 0-.6-.6L15 5l2.5-1a1 1 0 0 0 .6-.6L19 1Zm0 14 .9 2.4a1 1 0 0 0 .6.6l2.5 1-2.5.9a1 1 0 0 0-.6.6L19 23l-.9-2.5a1 1 0 0 0-.6-.6L15 19l2.5-1a1 1 0 0 0 .6-.6L19 15Z" />
                        </svg>
                        Клонировать с ИИ
                    </button>
                    <div class="flex items-center gap-2">
                        <RouterLink :to="{ name: 'form', params: { id: form.id }, query: { tab: 'leads' } }" class="btn">Заявки</RouterLink>
                        <button type="button" class="btn" :disabled="copying === form.id" :aria-label="`Копировать форму «${form.name}»`" @click="duplicate(form)">
                            {{ copying === form.id ? 'Копируем…' : 'Копировать' }}
                        </button>
                        <button
                            type="button"
                            class="btn ml-auto px-2"
                            :title="form.status === 'active' ? 'В архив' : 'Вернуть из архива'"
                            :aria-label="form.status === 'active' ? `Отправить форму «${form.name}» в архив` : `Вернуть форму «${form.name}» из архива`"
                            @click="setStatus(form, form.status === 'active' ? 'archive' : 'active')"
                        >
                            <svg viewBox="0 0 20 20" class="size-5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <template v-if="form.status === 'active'">
                                    <path d="M3 4.5h14v3H3zM4.5 7.5v8h11v-8M8 11h4" />
                                </template>
                                <template v-else>
                                    <path d="M4 8 7 5M4 8l3 3M4 8h8a4 4 0 0 1 0 8H9" />
                                </template>
                            </svg>
                        </button>
                        <button type="button" class="btn btn-danger px-2" title="Удалить" :aria-label="`Удалить форму «${form.name}»`" @click="remove(form)">
                            <svg viewBox="0 0 20 20" class="size-5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M4 5.5h12M8 5.5V4h4v1.5M5.5 5.5l.7 10h7.6l.7-10M8.5 8.5v4.5M11.5 8.5v4.5" />
                            </svg>
                        </button>
                    </div>
                </div>
            </li>
        </ul>

        <nav v-if="lastPage > 1" class="mt-6 flex items-center justify-center gap-3 text-sm" aria-label="Страницы">
            <button type="button" class="btn" :disabled="filters.page <= 1" @click="filters.page--">Назад</button>
            <span class="text-neutral-600">{{ filters.page }} из {{ lastPage }}</span>
            <button type="button" class="btn" :disabled="filters.page >= lastPage" @click="filters.page++">Вперёд</button>
        </nav>

        <AiCloneDialog ref="aiCloneDialog" v-model:quota="aiQuota" @cloned="load" />
    </AppLayout>
</template>
