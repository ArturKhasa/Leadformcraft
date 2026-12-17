<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import api from '../api';
import AppLayout from '../layouts/AppLayout.vue';
import AnalyticsPanel from '../components/editor/AnalyticsPanel.vue';
import BlocksEditor from '../components/editor/BlocksEditor.vue';
import FirstLeadChecklist from '../components/editor/FirstLeadChecklist.vue';
import LeadsPanel from '../components/editor/LeadsPanel.vue';
import MainSettings from '../components/editor/MainSettings.vue';
import SharePanel from '../components/editor/SharePanel.vue';
import WebhookPanel from '../components/editor/WebhookPanel.vue';
import FormRenderer from '../components/form/FormRenderer.vue';
import { errorMessage } from '../lib/format';
import { useSaveStatus } from '../lib/saving';

const TABS = [
    { code: 'builder', label: 'Конструктор' },
    { code: 'share', label: 'Поделиться' },
    { code: 'webhook', label: 'Webhook' },
    { code: 'leads', label: 'Заявки' },
    { code: 'analytics', label: 'Аналитика' },
];

const SAVED_FIELDS = [
    'name', 'companyTitle', 'title', 'description', 'descriptionBelowForm', 'avatarImageId', 'coverEnabled', 'coverImageId', 'theme', 'buttonText',
    'successTitle', 'successMessage', 'successUrl', 'submitOnce', 'privacyEnabled', 'privacyUrl', 'yandexMetrikaId', 'vkPixelId', 'avitoPixelId', 'notifyOnLead',
];
const REQUIRED_FIELDS = ['name', 'buttonText', 'successTitle'];

const route = useRoute();
const router = useRouter();
const formUrl = `/forms/${route.params.id}`;

const form = ref(null);
const loadMessage = ref('');
const { pending, error: saveError, savedOnce, track } = useSaveStatus();

const tab = computed(() => (TABS.some((item) => item.code === route.query.tab) ? route.query.tab : 'builder'));

// Предпросмотр: собственные ответы и переключатель экрана.
const previewValues = reactive({});
const previewScreen = ref('form');
const previewPrivacy = ref(false);

let saved = {};
let saveTimer = null;

onMounted(async () => {
    try {
        const { data } = await api.get(formUrl);
        form.value = data.data;
        saved = snapshot();
        watch(snapshot, scheduleSave);
    } catch (error) {
        loadMessage.value = error.response?.status === 404 || error.response?.status === 403 ? 'Форма не найдена.' : errorMessage(error);
    }
});

onBeforeUnmount(() => {
    if (saveTimer) {
        clearTimeout(saveTimer);
        save();
    }
});

function snapshot() {
    return Object.fromEntries(SAVED_FIELDS.map((field) => [field, form.value[field]]));
}

function scheduleSave() {
    clearTimeout(saveTimer);
    saveTimer = setTimeout(save, 600);
}

/** Отправляет только изменившиеся поля; пустые обязательные поля ждут, пока их заполнят. */
function save() {
    saveTimer = null;
    const current = snapshot();
    const changes = Object.fromEntries(
        Object.entries(current).filter(
            ([field, value]) => value !== saved[field] && !(REQUIRED_FIELDS.includes(field) && !String(value ?? '').trim()),
        ),
    );

    if (!Object.keys(changes).length) {
        return;
    }

    track(api.patch(formUrl, changes))
        .then(() => {
            saved = { ...saved, ...changes };
        })
        .catch(() => {});
}

async function setStatus(status) {
    try {
        await track(api.patch(formUrl, { status }));
        form.value.status = status;
    } catch {
        // Текст ошибки уже показан индикатором сохранения.
    }
}

function selectTab(code) {
    router.replace({ query: code === 'builder' ? {} : { tab: code } });
}
</script>

<template>
    <AppLayout wide>
        <p v-if="loadMessage" role="alert" class="rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">
            {{ loadMessage }}
            <RouterLink :to="{ name: 'home' }" class="ml-2 underline">К списку форм</RouterLink>
        </p>
        <p v-else-if="!form" class="text-neutral-500" role="status">Загрузка…</p>

        <template v-else>
            <div class="flex flex-wrap items-center gap-3">
                <RouterLink :to="{ name: 'home' }" class="btn" aria-label="К списку форм">←</RouterLink>
                <input
                    v-model="form.name"
                    type="text"
                    maxlength="255"
                    aria-label="Название формы"
                    class="input min-w-48 flex-1 border-transparent bg-transparent text-xl font-semibold hover:border-neutral-300 focus:bg-white"
                />
                <span class="text-sm" :class="saveError ? 'text-red-600' : 'text-neutral-500'" role="status" aria-live="polite">
                    {{ saveError ? saveError : pending ? 'Сохраняем…' : savedOnce ? 'Сохранено' : '' }}
                </span>
                <span v-if="form.status === 'archive'" class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-medium text-amber-800">В архиве — форма закрыта</span>
                <button v-if="form.status === 'active'" type="button" class="btn" @click="setStatus('archive')">В архив</button>
                <button v-else type="button" class="btn" @click="setStatus('active')">Вернуть из архива</button>
                <a :href="form.publicUrl" target="_blank" rel="noopener" class="btn btn-primary">Открыть форму</a>
            </div>

            <FirstLeadChecklist v-if="form.leadsCount === 0 && form.status === 'active' && tab !== 'share'" :form="form" @share="selectTab('share')" />

            <div class="mt-5 flex gap-1 overflow-x-auto border-b border-neutral-200" role="tablist" aria-label="Разделы формы">
                <button
                    v-for="item in TABS"
                    :key="item.code"
                    type="button"
                    role="tab"
                    :aria-selected="tab === item.code"
                    class="-mb-px whitespace-nowrap border-b-2 px-4 py-2.5 text-sm font-medium"
                    :class="tab === item.code ? 'border-brand-600 text-brand-700' : 'border-transparent text-neutral-500 hover:text-neutral-900'"
                    @click="selectTab(item.code)"
                >
                    {{ item.label }}
                </button>
            </div>

            <div v-if="tab === 'builder'" class="mt-6 grid items-start gap-8 lg:grid-cols-[minmax(0,1fr)_26rem]">
                <div class="flex min-w-0 flex-col gap-6">
                    <!-- На телефоне предпросмотр уезжает под все настройки -->
                    <a href="#form-preview" class="btn self-start lg:hidden">Посмотреть, как выглядит форма ↓</a>
                    <MainSettings :form="form" />
                    <BlocksEditor :form="form" :track="track" />
                </div>

                <aside id="form-preview" class="min-w-0 scroll-mt-4 lg:sticky lg:top-6" aria-label="Предпросмотр">
                    <div class="mb-3 flex items-center justify-between">
                        <h2 class="text-sm font-medium text-neutral-500">Предпросмотр</h2>
                        <div class="flex rounded-md border border-neutral-300 bg-white p-0.5 text-sm">
                            <button
                                v-for="option in [
                                    { code: 'form', label: 'Форма' },
                                    { code: 'success', label: 'После отправки' },
                                ]"
                                :key="option.code"
                                type="button"
                                :aria-pressed="previewScreen === option.code"
                                class="rounded px-2.5 py-1"
                                :class="previewScreen === option.code ? 'bg-brand-600 text-white' : 'text-neutral-700 hover:bg-neutral-100'"
                                @click="previewScreen = option.code"
                            >
                                {{ option.label }}
                            </button>
                        </div>
                    </div>
                    <div class="rounded-2xl bg-neutral-200/60 p-4">
                        <FormRenderer
                            v-model:privacy="previewPrivacy"
                            :form="form"
                            :values="previewValues"
                            :screen="previewScreen"
                            @submit="previewScreen = 'success'"
                        />
                    </div>
                </aside>
            </div>

            <SharePanel v-else-if="tab === 'share'" :form="form" class="mt-6" />
            <WebhookPanel v-else-if="tab === 'webhook'" :form="form" class="mt-6" />
            <LeadsPanel v-else-if="tab === 'leads'" :form="form" class="mt-6" />
            <AnalyticsPanel v-else :form="form" class="mt-6" />
        </template>
    </AppLayout>
</template>
