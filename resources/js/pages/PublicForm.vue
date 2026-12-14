<script setup>
import { onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import api from '../api';
import { initAnalytics, trackLead, trackProgress } from '../lib/analytics';
import AppLogo from '../components/AppLogo.vue';
import FormRenderer from '../components/form/FormRenderer.vue';
import { blockMeta } from '../lib/constants';
import { miniApp } from '../lib/miniApp';
import { visitMeta, visitorId } from '../lib/visitor';

const route = useRoute();
const visitor = visitorId();

// В мини-приложении соцсети сервер узнаёт посетителя по подписанным данным запуска.
const app = miniApp(route);
const request = app?.request ?? {};

let base = `/public/forms/${route.params.id}`;
const meta = visitMeta();

// В мини-приложении метки приходят не из адреса страницы, а из параметра запуска.
if (app) {
    Object.assign(meta.utm, app.utm);
}

const form = ref(null);
const notFound = ref(false);
const screen = ref('form');
const values = reactive({});
const errors = ref({});
const message = ref('');
const privacy = ref(false);
const submitting = ref(false);

let draftTimer = null;

onMounted(async () => {
    try {
        if (app) {
            app.start();
            base = `/public/forms/${await appFormId()}`;
        }

        const { data } = await api.get(base, { ...request, params: { ...request.params, visitorId: visitor } });
        form.value = data.data;
        screen.value = data.alreadySubmitted ? 'already' : 'form';
        document.title = form.value.title || form.value.companyTitle || document.title;
        prefill(data.prefill);
        app?.profile?.().then(prefill);
        initAnalytics(form.value);
        api.post(`${base}/views`, { visitorId: visitor }, request).catch(() => {});
    } catch {
        notFound.value = true;
    }
});

/** Форма из ссылки ?startapp=<id>, иначе — форма по умолчанию, выбранная владельцем для кнопки бота. */
async function appFormId() {
    if (app.formId) {
        return app.formId;
    }
    if (!app.defaultFormUrl) {
        throw new Error('В ссылке нет формы');
    }

    return (await api.get(app.defaultFormUrl)).data.defaultFormId;
}

onBeforeUnmount(() => clearTimeout(draftTimer));

/**
 * Контактные поля можно заранее заполнить параметрами ссылки: ?firstName=…&phone=…
 * В мини-приложении имя и фамилия приходят из профиля соцсети (profile); параметры ссылки и уже введённое важнее.
 */
function prefill(profile) {
    const params = new URLSearchParams(location.search);

    for (const block of form.value.blocks) {
        const param = blockMeta(block.type)?.param;
        const value = param && (params.get(param) || profile?.[param]);
        if (value && !values[block.id]) {
            values[block.id] = String(value).slice(0, 255);
        }
    }
}

function payload() {
    return { visitorId: visitor, values, meta, privacy: privacy.value };
}

// Галочка согласия не шлёт change, поэтому за ней следим отдельно.
watch(privacy, () => trackProgress(form.value, values, privacy.value));

function onChange() {
    trackProgress(form.value, values, privacy.value);
    clearTimeout(draftTimer);
    draftTimer = setTimeout(() => api.put(`${base}/draft`, payload(), request).catch(() => {}), 1500);
}

async function onSubmit() {
    if (submitting.value) {
        return;
    }

    clearTimeout(draftTimer);
    submitting.value = true;
    errors.value = {};
    message.value = '';

    try {
        await api.post(`${base}/leads`, payload(), request);
        screen.value = 'success';
        trackLead();
        window.scrollTo({ top: 0 });
    } catch (error) {
        const status = error.response?.status;

        if (status === 422) {
            errors.value = mapErrors(error.response.data.errors ?? {});
            message.value = 'Проверьте выделенные поля.';
        } else if (status === 409) {
            screen.value = 'already';
        } else if (status === 429) {
            message.value = 'Слишком много попыток. Подождите минуту и попробуйте снова.';
        } else {
            message.value = 'Не удалось отправить форму. Попробуйте ещё раз.';
        }
    } finally {
        submitting.value = false;
    }
}

/** Ключи ошибок Laravel вида `values.<blockId>.options.0` сводятся к id блока. */
function mapErrors(source) {
    const mapped = {};

    for (const [key, messages] of Object.entries(source)) {
        const target = key.startsWith('values.') ? key.split('.')[1] : key;
        mapped[target] ??= messages[0];
    }

    return mapped;
}
</script>

<template>
    <main class="flex min-h-screen flex-col items-center bg-neutral-100 px-3 py-6 sm:py-10">
        <FormRenderer
            v-if="form"
            v-model:privacy="privacy"
            :form="form"
            :values="values"
            :errors="errors"
            :screen="screen"
            :submitting="submitting"
            :message="message"
            :request-phone="app?.requestPhone"
            :request-email="app?.requestEmail"
            @change="onChange"
            @submit="onSubmit"
        />
        <div v-else-if="notFound" class="card mt-20 max-w-sm p-8 text-center">
            <h1 class="text-lg font-semibold text-neutral-900">Форма недоступна</h1>
            <p class="mt-2 text-neutral-600">Возможно, она была отключена или ссылка неверна.</p>
        </div>
        <p v-else class="mt-20 text-neutral-500" role="status">Загрузка…</p>

        <a href="https://leadformcraft.ru" target="_blank" rel="noopener" class="mt-auto flex items-center gap-2 rounded-sm pt-8 text-sm text-neutral-500 hover:text-neutral-800">
            Сделано в <AppLogo class="text-[15px]" />
        </a>
    </main>
</template>
