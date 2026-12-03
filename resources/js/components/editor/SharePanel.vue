<script setup>
import { computed, onMounted, ref } from 'vue';
import api from '../../api';
import { isAdmin } from '../../auth';

const props = defineProps({
    form: { type: Object, required: true },
});

const copied = ref('');

const embedCode = computed(
    () => `<iframe src="${props.form.publicUrl}" width="100%" height="760" style="border:0;max-width:480px" title="${(props.form.title || props.form.name).replace(/"/g, '&quot;')}"></iframe>`,
);
// Свои чат-боты MAX: форма открывается в мини-приложении выбранного бота.
const maxBots = ref(null);
const maxBotId = ref(null);
const maxBot = computed(() => maxBots.value?.find((bot) => bot.id === maxBotId.value) ?? null);
const maxLink = computed(() => (maxBot.value ? `https://max.ru/${maxBot.value.username}?startapp=${props.form.id}` : ''));

onMounted(async () => {
    try {
        const { data } = await api.get('/max-bots');
        maxBots.value = data.data;
        // Свой бот идёт в списке первым; если его нет — общий бот сервиса.
        maxBotId.value = data.data[0]?.id ?? null;
    } catch {
        maxBots.value = [];
    }
});

const utmExample = computed(() => `${props.form.publicUrl}?utm_source=vk&utm_medium=cpc&utm_campaign=winter`);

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
    <div class="flex max-w-3xl flex-col gap-6">
        <p v-if="form.status !== 'active'" class="rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-800" role="status">
            Форма в архиве: ссылка покажет «Форма недоступна», пока вы не вернёте её из архива.
        </p>

        <section class="card flex flex-col gap-3 p-5">
            <h2 class="text-base font-semibold text-neutral-900">Ссылка на форму</h2>
            <div class="flex gap-2">
                <input :value="form.publicUrl" readonly aria-label="Ссылка на форму" class="input" @focus="$event.target.select()" />
                <button type="button" class="btn btn-primary shrink-0" @click="copy('link', form.publicUrl)">{{ copied === 'link' ? 'Скопировано' : 'Копировать' }}</button>
            </div>
        </section>

        <section class="card flex flex-col gap-3 p-5" aria-labelledby="share-max-title">
            <h2 id="share-max-title" class="text-base font-semibold text-neutral-900">Мини-приложение MAX</h2>
            <p class="text-sm text-neutral-600">
                Форма откроется внутри MAX в чат-боте: имя подставится из профиля, а в заявке сохранится, кто её оставил.
            </p>

            <p v-if="maxBots === null" class="text-sm text-neutral-500" role="status">Загрузка…</p>
            <template v-else-if="maxBots.length">
                <div v-if="maxBots.length > 1">
                    <label for="share-max-bot" class="label">Чат-бот</label>
                    <select id="share-max-bot" v-model="maxBotId" class="input">
                        <option v-for="bot in maxBots" :key="bot.id" :value="bot.id">
                            {{ bot.name }} (@{{ bot.username }}){{ bot.shared ? ' — общий бот сервиса' : '' }}
                        </option>
                    </select>
                </div>
                <div class="flex gap-2">
                    <input :value="maxLink" readonly :aria-label="`Ссылка на форму в боте ${maxBot?.name ?? ''}`" class="input" @focus="$event.target.select()" />
                    <button type="button" class="btn btn-primary shrink-0" @click="copy('max', maxLink)">{{ copied === 'max' ? 'Скопировано' : 'Копировать' }}</button>
                </div>
                <p v-if="maxBot?.shared && !maxBot.canManage" class="text-xs text-neutral-500">
                    Это общий бот сервиса «{{ maxBot.name }}»: работает сразу, без настройки. Чтобы форма открывалась под вашим названием и ваш бот мог
                    писать людям, подключите своего в разделе
                    <RouterLink :to="{ name: 'max-bots' }" class="text-brand-700 underline">«Чат-боты MAX»</RouterLink>.
                </p>
                <p v-else class="text-xs text-neutral-500">
                    Ссылка открывает именно эту форму. Кнопка мини-приложения в самом боте открывает форму по умолчанию — её выбирают в разделе
                    <RouterLink :to="{ name: 'max-bots' }" class="text-brand-700 underline">«Чат-боты MAX»</RouterLink>.
                </p>
            </template>
            <RouterLink v-else-if="isAdmin" :to="{ name: 'max-bots' }" class="btn self-start">Подключить чат-бот MAX</RouterLink>
            <p v-else class="text-sm text-neutral-500">В пространстве пока нет ботов MAX. Подключить бота может админ.</p>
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
    </div>
</template>
