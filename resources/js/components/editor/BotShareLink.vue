<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { isAdmin } from '../../auth';
import { buildMaxStartParam, MAX_START_PARAM_LIMIT } from '../../lib/max';

/** Ссылка на форму в мини-приложении чат-бота MAX или Telegram. */
const props = defineProps({
    form: { type: Object, required: true },
    // Боты этого мессенджера, доступные пространству; null — ещё загружаются
    bots: { type: Array, default: null },
    messenger: { type: String, required: true },
});

const emit = defineEmits(['copy']);

const UTM_FIELDS = [
    { key: 'source', label: 'utm_source', placeholder: 'vk' },
    { key: 'medium', label: 'utm_medium', placeholder: 'cpc' },
    { key: 'campaign', label: 'utm_campaign', placeholder: 'winter_sale' },
    { key: 'content', label: 'utm_content', placeholder: 'banner_1' },
    { key: 'term', label: 'utm_term', placeholder: '' },
];

const botId = ref(null);
const bot = computed(() => props.bots?.find((item) => item.id === botId.value) ?? null);
// Мессенджер не передаёт обычные ?utm_…, поэтому метки упаковываются в параметр запуска.
const utm = reactive({ source: '', medium: '', campaign: '', content: '', term: '' });
const startParam = computed(() => buildMaxStartParam(props.form.id, utm));
const tooLong = computed(() => startParam.value.length > MAX_START_PARAM_LIMIT);
const link = computed(() => (bot.value ? `${bot.value.link}?startapp=${startParam.value}` : ''));

// Свой бот идёт в списке первым; если его нет — общий бот сервиса.
watch(
    () => props.bots,
    (bots) => (botId.value = bots?.[0]?.id ?? null),
    { immediate: true },
);
</script>

<template>
    <section class="card flex flex-col gap-3 p-5">
        <h2 class="text-base font-semibold text-neutral-900">Мини-приложение {{ messenger }}</h2>
        <p class="text-sm text-neutral-600">
            Форма откроется внутри {{ messenger }} в чат-боте: имя подставится из профиля, номер телефона человек отдаст одним нажатием, а в заявке
            сохранится, кто её оставил.
        </p>

        <p v-if="bots === null" class="text-sm text-neutral-500" role="status">Загрузка…</p>
        <template v-else-if="bots.length">
            <div v-if="bots.length > 1">
                <label :for="`share-bot-${messenger}`" class="label">Чат-бот</label>
                <select :id="`share-bot-${messenger}`" v-model="botId" class="input">
                    <option v-for="item in bots" :key="item.id" :value="item.id">
                        {{ item.name }} (@{{ item.username }}){{ item.shared ? ' — общий бот сервиса' : '' }}
                    </option>
                </select>
            </div>
            <div class="flex gap-2">
                <input :value="link" readonly :aria-label="`Ссылка на форму в боте ${bot?.name ?? ''}`" class="input" @focus="$event.target.select()" />
                <button type="button" class="btn btn-primary shrink-0" :disabled="tooLong" @click="emit('copy', link, $event)">Копировать</button>
            </div>
            <p v-if="tooLong" role="alert" class="text-sm text-red-600">
                Ссылка получилась длиннее, чем принимает {{ messenger }} ({{ startParam.length }} из {{ MAX_START_PARAM_LIMIT }} символов). Сократите метки.
            </p>

            <details class="text-sm">
                <summary class="cursor-pointer rounded-sm font-medium text-neutral-800">UTM-метки для этой ссылки</summary>
                <div class="mt-3 flex flex-col gap-3">
                    <p class="text-xs text-neutral-500">
                        Заполните нужные метки — они встроятся в ссылку и сохранятся в заявке так же, как у обычной ссылки на форму. Дописывать
                        <code class="rounded bg-neutral-100 px-1">?utm_source=…</code> к ссылке в {{ messenger }} бесполезно: мессенджер такие параметры
                        отбрасывает.
                    </p>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div v-for="field in UTM_FIELDS" :key="field.key">
                            <label :for="`share-${messenger}-utm-${field.key}`" class="label">{{ field.label }}</label>
                            <input :id="`share-${messenger}-utm-${field.key}`" v-model.trim="utm[field.key]" type="text" maxlength="255" :placeholder="field.placeholder" class="input" />
                        </div>
                    </div>
                    <p class="text-xs text-neutral-500">
                        Латиница, цифры, «_» и «-» остаются в ссылке как есть — так же можно вписать макрос рекламного кабинета, например
                        <code class="rounded bg-neutral-100 px-1">{campaign_id}</code>. Кириллица и пробелы тоже работают, но в ссылке будут закодированы.
                    </p>
                </div>
            </details>
            <p v-if="bot?.shared && !bot.canManage" class="text-xs text-neutral-500">
                Это общий бот сервиса «{{ bot.name }}»: работает сразу, без настройки. Чтобы форма открывалась под вашим названием и ваш бот мог писать
                людям, подключите своего в разделе
                <RouterLink :to="{ name: 'max-bots' }" class="text-brand-700 underline">«Чат-боты»</RouterLink>.
            </p>
            <p v-else class="text-xs text-neutral-500">
                Ссылка открывает именно эту форму. Кнопка мини-приложения в самом боте открывает форму по умолчанию — её выбирают в разделе
                <RouterLink :to="{ name: 'max-bots' }" class="text-brand-700 underline">«Чат-боты»</RouterLink>.
            </p>
        </template>
        <RouterLink v-else-if="isAdmin" :to="{ name: 'max-bots' }" class="btn self-start">Подключить чат-бот {{ messenger }}</RouterLink>
        <p v-else class="text-sm text-neutral-500">В пространстве пока нет ботов {{ messenger }}. Подключить бота может админ.</p>
    </section>
</template>
