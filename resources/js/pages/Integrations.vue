<script setup>
import { onMounted, reactive, ref } from 'vue';
import api from '../api';
import AppLayout from '../layouts/AppLayout.vue';
import { errorMessage } from '../lib/format';

const webhooks = ref([]);
const loading = ref(true);
const message = ref('');
const copied = ref('');

// Одна форма и для новой интеграции, и для правки существующей (id задан).
const draft = reactive({ id: null, name: '', url: '' });
const draftError = ref('');
const saving = ref(false);

onMounted(async () => {
    try {
        webhooks.value = (await api.get('/workspace/webhooks')).data.data;
    } catch (error) {
        message.value = errorMessage(error, 'Не удалось загрузить интеграции.');
    } finally {
        loading.value = false;
    }
});

function replace(webhook) {
    const index = webhooks.value.findIndex((item) => item.id === webhook.id);
    index === -1 ? webhooks.value.push(webhook) : webhooks.value.splice(index, 1, webhook);
}

function edit(webhook) {
    Object.assign(draft, { id: webhook.id, name: webhook.name, url: webhook.url });
    draftError.value = '';
    document.getElementById('integration-name')?.focus();
}

function resetDraft() {
    Object.assign(draft, { id: null, name: '', url: '' });
    draftError.value = '';
}

async function saveDraft() {
    if (saving.value) {
        return;
    }

    saving.value = true;
    draftError.value = '';
    const payload = { name: draft.name.trim(), url: draft.url.trim() };

    try {
        const { data } = draft.id ? await api.patch(`/workspace/webhooks/${draft.id}`, payload) : await api.post('/workspace/webhooks', payload);
        replace(data.data);
        resetDraft();
    } catch (error) {
        draftError.value = errorMessage(error, 'Не удалось сохранить интеграцию.');
    } finally {
        saving.value = false;
    }
}

async function regenerate(webhook) {
    if (!confirm(`Выпустить новый секрет для «${webhook.name}»? Подпись со старым секретом перестанет совпадать во всех формах с этой интеграцией.`)) {
        return;
    }

    try {
        replace((await api.patch(`/workspace/webhooks/${webhook.id}`, { name: webhook.name, url: webhook.url, regenerateSecret: true })).data.data);
    } catch (error) {
        message.value = errorMessage(error);
    }
}

async function remove(webhook) {
    const used = webhook.formsCount ? ` Её используют форм: ${webhook.formsCount} — они перестанут отправлять заявки, пока в них не выберут другой адрес.` : '';

    if (!confirm(`Удалить интеграцию «${webhook.name}»?${used}`)) {
        return;
    }

    try {
        await api.delete(`/workspace/webhooks/${webhook.id}`);
        webhooks.value = webhooks.value.filter((item) => item.id !== webhook.id);
        if (draft.id === webhook.id) {
            resetDraft();
        }
    } catch (error) {
        message.value = errorMessage(error);
    }
}

async function copy(key, text) {
    try {
        await navigator.clipboard.writeText(text);
        copied.value = key;
        setTimeout(() => (copied.value = ''), 2000);
    } catch {
        copied.value = '';
    }
}
</script>

<template>
    <AppLayout>
        <h1 class="text-3xl font-extrabold tracking-tight text-neutral-950">Интеграции</h1>
        <p class="mt-2 max-w-2xl text-neutral-600">
            Заведите адрес вашей CRM один раз — участники пространства выберут его на вкладке Webhook у своих форм, не зная ни адреса, ни секрета.
            Заявки приходят POST-запросом в формате JSON; в них указаны форма и её автор.
        </p>

        <p v-if="message" role="alert" class="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">{{ message }}</p>

        <form class="card mt-6 flex max-w-3xl flex-col gap-3 p-5" novalidate @submit.prevent="saveDraft">
            <h2 class="text-base font-semibold text-neutral-900">{{ draft.id ? 'Изменить интеграцию' : 'Добавить интеграцию' }}</h2>
            <div class="grid gap-3 sm:grid-cols-[14rem_1fr]">
                <div>
                    <label for="integration-name" class="label">Название</label>
                    <input id="integration-name" v-model="draft.name" type="text" maxlength="100" placeholder="Битрикс24" class="input" />
                </div>
                <div>
                    <label for="integration-url" class="label">Адрес</label>
                    <input
                        id="integration-url"
                        v-model="draft.url"
                        type="url"
                        inputmode="url"
                        maxlength="2048"
                        placeholder="https://crm.example.com/api/leads"
                        :aria-invalid="Boolean(draftError)"
                        :aria-describedby="draftError ? 'integration-error' : null"
                        class="input"
                        :class="draftError ? 'border-red-500' : ''"
                    />
                </div>
            </div>
            <p v-if="draftError" id="integration-error" role="alert" class="text-sm text-red-600">{{ draftError }}</p>
            <div class="flex gap-2">
                <button type="submit" class="btn btn-primary" :disabled="saving || !draft.name.trim() || !draft.url.trim()">
                    {{ saving ? 'Сохраняем…' : draft.id ? 'Сохранить' : 'Добавить' }}
                </button>
                <button v-if="draft.id" type="button" class="btn" @click="resetDraft">Отмена</button>
            </div>
        </form>

        <p v-if="loading" class="mt-6 text-neutral-500" role="status">Загрузка…</p>
        <p v-else-if="!webhooks.length" class="card mt-6 max-w-3xl p-8 text-center text-neutral-600">
            Интеграций пока нет. Без них каждый участник вводит адрес CRM в своей форме сам.
        </p>

        <ul v-else class="mt-6 flex max-w-3xl flex-col gap-4">
            <li v-for="webhook in webhooks" :key="webhook.id" class="card flex flex-col gap-3 p-5">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <h2 class="font-semibold text-neutral-900">{{ webhook.name }}</h2>
                    <span class="text-sm text-neutral-500">форм с этой интеграцией: {{ webhook.formsCount ?? 0 }}</span>
                    <span class="ml-auto flex gap-2">
                        <button type="button" class="btn" @click="edit(webhook)">Изменить</button>
                        <button type="button" class="btn btn-danger" @click="remove(webhook)">Удалить</button>
                    </span>
                </div>
                <p class="text-sm break-all text-neutral-700">{{ webhook.url }}</p>
                <div>
                    <span class="label">Секрет подписи</span>
                    <div class="flex gap-2">
                        <input :value="webhook.secret" readonly :aria-label="`Секрет подписи ${webhook.name}`" class="input font-mono text-xs" @focus="$event.target.select()" />
                        <button type="button" class="btn shrink-0" @click="copy(webhook.id, webhook.secret)">{{ copied === webhook.id ? 'Скопировано' : 'Копировать' }}</button>
                        <button type="button" class="btn shrink-0" @click="regenerate(webhook)">Перевыпустить</button>
                    </div>
                    <p class="mt-1 text-xs text-neutral-500">
                        Каждый запрос подписан: заголовок <code class="rounded bg-neutral-100 px-1">X-LeadForm-Signature</code> равен
                        <code class="rounded bg-neutral-100 px-1">sha256=HMAC(тело запроса, секрет)</code>. Пример проверки и состав запроса — на вкладке Webhook любой формы.
                    </p>
                </div>
            </li>
        </ul>
    </AppLayout>
</template>
