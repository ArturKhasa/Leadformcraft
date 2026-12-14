<script setup>
import { computed, onMounted, ref } from 'vue';
import api from '../../api';
import { trackStep } from '../../lib/events';
import BotShareLink from './BotShareLink.vue';
import VkShareLink from './VkShareLink.vue';

const props = defineProps({
    form: { type: Object, required: true },
});

const copied = ref('');

const embedCode = computed(
    () => `<iframe src="${props.form.publicUrl}" width="100%" height="760" style="border:0;max-width:480px" title="${(props.form.title || props.form.name).replace(/"/g, '&quot;')}"></iframe>`,
);
// Где разместить форму: сайт или мини-приложение соцсети.
const tab = ref('site');
const bots = ref(null);
const vk = ref({ appId: null, okAppId: null });
const botsOf = (platform) => bots.value?.filter((bot) => bot.platform === platform) ?? null;

const tabs = computed(() => [
    { code: 'site', label: 'Сайт' },
    { code: 'max', label: 'MAX' },
    { code: 'telegram', label: 'Telegram' },
    // VK и Одноклассники появляются, когда у сервиса подключено мини-приложение VK.
    ...(vk.value.appId ? [{ code: 'vk', label: 'ВКонтакте' }] : []),
    ...(vk.value.okAppId ? [{ code: 'ok', label: 'Одноклассники' }] : []),
]);

onMounted(async () => {
    trackStep('share_opened', props.form.id);

    try {
        const { data } = await api.get('/max-bots');
        bots.value = data.data;
        vk.value = data.vk ?? vk.value;
    } catch {
        bots.value = [];
    }
});

const utmExample = computed(() => `${props.form.publicUrl}?utm_source=vk&utm_medium=cpc&utm_campaign=winter`);

async function copy(key, text) {
    try {
        await navigator.clipboard.writeText(text);
        trackStep('link_copied', props.form.id);
        copied.value = key;
        setTimeout(() => (copied.value = ''), 2000);
    } catch {
        copied.value = '';
    }
}

/** Копирование из вложенных блоков: подтверждение показывает сама нажатая кнопка. */
async function copyFromButton(text, event) {
    const button = event.currentTarget;

    try {
        await navigator.clipboard.writeText(text);
        trackStep('link_copied', props.form.id);
        button.textContent = 'Скопировано';
        setTimeout(() => (button.textContent = 'Копировать'), 2000);
    } catch {
        button.textContent = 'Копировать';
    }
}
</script>

<template>
    <div class="flex max-w-3xl flex-col gap-6">
        <p v-if="form.status !== 'active'" class="rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-800" role="status">
            Форма в архиве: ссылка покажет «Форма недоступна», пока вы не вернёте её из архива.
        </p>

        <div class="flex flex-wrap gap-1 rounded-md border border-neutral-300 bg-white p-0.5 text-sm self-start" role="group" aria-label="Где разместить форму">
            <button
                v-for="item in tabs"
                :key="item.code"
                type="button"
                :aria-pressed="tab === item.code"
                class="rounded px-3 py-1.5"
                :class="tab === item.code ? 'bg-brand-600 text-white' : 'text-neutral-700 hover:bg-neutral-100'"
                @click="tab = item.code"
            >
                {{ item.label }}
            </button>
        </div>

        <BotShareLink v-if="tab === 'max'" :form="form" :bots="botsOf('max')" messenger="MAX" @copy="copyFromButton" />
        <BotShareLink v-else-if="tab === 'telegram'" :form="form" :bots="botsOf('telegram')" messenger="Telegram" @copy="copyFromButton" />
        <VkShareLink v-else-if="tab === 'vk'" :form="form" :app-url="`https://vk.com/app${vk.appId}`" network="ВКонтакте" is-vk @copy="copyFromButton" />
        <VkShareLink v-else-if="tab === 'ok'" :form="form" :app-url="`https://ok.ru/app/${vk.okAppId}`" network="Одноклассники" @copy="copyFromButton" />

        <template v-else>
            <section class="card flex flex-col gap-3 p-5">
                <h2 class="text-base font-semibold text-neutral-900">Ссылка на форму</h2>
                <div class="flex gap-2">
                    <input :value="form.publicUrl" readonly aria-label="Ссылка на форму" class="input" @focus="$event.target.select()" />
                    <button type="button" class="btn btn-primary shrink-0" @click="copy('link', form.publicUrl)">{{ copied === 'link' ? 'Скопировано' : 'Копировать' }}</button>
                </div>
            </section>

            <section class="card flex flex-col gap-3 p-5">
                <h2 class="text-base font-semibold text-neutral-900">Встроить на сайт</h2>
                <textarea :value="embedCode" readonly rows="3" aria-label="Код для вставки" class="input font-mono text-xs" @focus="$event.target.select()" />
                <button type="button" class="btn self-start" @click="copy('embed', embedCode)">{{ copied === 'embed' ? 'Скопировано' : 'Копировать код' }}</button>
            </section>

            <section class="card flex flex-col gap-3 p-5 text-sm text-neutral-700">
                <h2 class="text-base font-semibold text-neutral-900">Метки и предзаполнение</h2>
                <p>
                    Добавьте к ссылке UTM-метки — они сохранятся в заявке, попадут в фильтры, аналитику и webhook. Параметр
                    <code class="rounded bg-neutral-100 px-1">source</code> задаёт источник вручную, иначе он определяется по сайту, с которого пришёл посетитель.
                </p>
                <code class="block overflow-x-auto rounded bg-neutral-100 p-2 text-xs">{{ utmExample }}</code>
                <p>
                    Контактные поля можно заполнить заранее:
                    <code class="rounded bg-neutral-100 px-1">firstName</code>, <code class="rounded bg-neutral-100 px-1">lastName</code>,
                    <code class="rounded bg-neutral-100 px-1">middleName</code>, <code class="rounded bg-neutral-100 px-1">birthday</code>,
                    <code class="rounded bg-neutral-100 px-1">phone</code>, <code class="rounded bg-neutral-100 px-1">email</code>,
                    <code class="rounded bg-neutral-100 px-1">city</code>.
                </p>
            </section>
        </template>
    </div>
</template>
