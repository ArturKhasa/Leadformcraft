<script setup>
import { onMounted, ref } from 'vue';
import api from '../api';
import AppLayout from '../layouts/AppLayout.vue';
import { errorMessage } from '../lib/format';

const bots = ref([]);
const forms = ref([]);
const canManage = ref(false);
const loading = ref(true);
const message = ref('');

const PLATFORMS = [
    { code: 'max', label: 'MAX' },
    { code: 'telegram', label: 'Telegram' },
];
const platformLabel = (code) => PLATFORMS.find((item) => item.code === code)?.label ?? code;

const platform = ref('max');
const token = ref('');
// Ник бота Telegram спрашиваем, только если сервер не смог узнать его у Telegram сам.
const username = ref('');
const needsUsername = ref(false);
const tokenError = ref('');
const adding = ref(false);
const copied = ref('');

onMounted(async () => {
    try {
        const { data } = await api.get('/max-bots');
        bots.value = data.data;
        forms.value = data.forms;
        canManage.value = data.canManage;
    } catch (error) {
        message.value = errorMessage(error, 'Не удалось загрузить чат-боты.');
    } finally {
        loading.value = false;
    }
});

async function addBot() {
    if (adding.value || !token.value.trim()) {
        return;
    }

    adding.value = true;
    tokenError.value = '';

    try {
        const { data } = await api.post('/max-bots', {
            token: token.value.trim(),
            platform: platform.value,
            username: needsUsername.value && username.value.trim() ? username.value.trim() : null,
        });
        bots.value = [...bots.value.filter((bot) => bot.id !== data.data.id), data.data];
        token.value = '';
        username.value = '';
        needsUsername.value = false;
    } catch (error) {
        needsUsername.value ||= Boolean(error.response?.data?.errors?.username);
        tokenError.value = errorMessage(error, 'Не удалось подключить бота.');
    } finally {
        adding.value = false;
    }
}

async function setDefaultForm(bot, formId) {
    message.value = '';

    try {
        const { data } = await api.patch(`/max-bots/${bot.id}`, { defaultFormId: formId || null });
        Object.assign(bot, data.data);
    } catch (error) {
        message.value = errorMessage(error);
    }
}

async function remove(bot) {
    if (!confirm(`Отключить бота «${bot.name}»? Ссылки на формы в этом боте перестанут подставлять имя и сохранять профиль человека.`)) {
        return;
    }

    try {
        await api.delete(`/max-bots/${bot.id}`);
        bots.value = bots.value.filter((item) => item.id !== bot.id);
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
        <h1 class="text-3xl font-extrabold tracking-tight text-neutral-950">Чат-боты</h1>
        <p class="mt-2 max-w-2xl text-neutral-600">
            Формы открываются внутри MAX и Telegram, в мини-приложении чат-бота: имя подставляется из профиля, в заявке видно, кто её оставил.
            Подключите своего бота — форма откроется под вашим названием, а ваш бот сможет написать человеку. Если у сервиса есть общий бот, им
            можно пользоваться сразу. Своих ботов подключает админ, ссылки на формы в них берут все участники.
        </p>

        <p v-if="message" role="alert" class="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">{{ message }}</p>

        <div class="mt-6 grid items-start gap-6" :class="canManage ? 'lg:grid-cols-[minmax(0,1fr)_22rem]' : 'max-w-3xl'">
            <div class="flex flex-col gap-6">
                <form v-if="canManage" class="card flex flex-col gap-3 p-5" novalidate @submit.prevent="addBot">
                    <h2 class="text-base font-semibold text-neutral-900">Подключить своего бота</h2>
                    <div class="flex self-start rounded-md border border-neutral-300 bg-white p-0.5 text-sm" role="group" aria-label="Мессенджер">
                        <button
                            v-for="item in PLATFORMS"
                            :key="item.code"
                            type="button"
                            :aria-pressed="platform === item.code"
                            class="rounded px-3 py-1.5"
                            :class="platform === item.code ? 'bg-brand-600 text-white' : 'text-neutral-700 hover:bg-neutral-100'"
                            @click="((platform = item.code), (tokenError = ''), (needsUsername = false))"
                        >
                            {{ item.label }}
                        </button>
                    </div>
                    <div>
                        <label for="max-bot-token" class="label">{{ platform === 'telegram' ? 'Токен бота из @BotFather' : 'Токен доступа' }}</label>
                        <div class="flex gap-2">
                            <input
                                id="max-bot-token"
                                v-model="token"
                                type="password"
                                autocomplete="off"
                                spellcheck="false"
                                maxlength="512"
                                :aria-invalid="Boolean(tokenError)"
                                aria-describedby="max-bot-token-hint"
                                class="input"
                                :class="tokenError ? 'border-red-500' : ''"
                            />
                            <button type="submit" class="btn btn-primary shrink-0" :disabled="adding || !token.trim()">
                                {{ adding ? 'Проверяем…' : 'Подключить' }}
                            </button>
                        </div>
                        <div v-if="needsUsername" class="mt-3">
                            <label for="telegram-bot-username" class="label">Ник бота</label>
                            <input id="telegram-bot-username" v-model="username" type="text" autocomplete="off" spellcheck="false" maxlength="33" placeholder="my_company_bot" class="input" />
                        </div>
                        <p v-if="tokenError" role="alert" class="mt-1 text-sm text-red-600">{{ tokenError }}</p>
                        <p id="max-bot-token-hint" class="mt-1 text-xs text-neutral-500">
                            Токен хранится в зашифрованном виде и нужен только для проверки, что форму открыл настоящий пользователь мессенджера.
                        </p>
                    </div>
                </form>

                <p v-if="loading" class="text-neutral-500" role="status">Загрузка…</p>

                <p v-else-if="!bots.length" class="card p-8 text-center text-neutral-600">
                    {{ canManage ? 'Пока нет подключённых ботов. Вставьте токен доступа выше.' : 'В пространстве пока нет ботов. Подключить бота может админ.' }}
                </p>

                <ul v-else class="flex flex-col gap-4">
                    <li v-for="bot in bots" :key="bot.id" class="card flex flex-col gap-4 p-5">
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                            <h2 class="font-semibold text-neutral-900">{{ bot.name }}</h2>
                            <span class="rounded-full bg-neutral-200 px-2 py-0.5 text-xs font-medium text-neutral-700">{{ platformLabel(bot.platform) }}</span>
                            <a :href="bot.link" target="_blank" rel="noopener" class="text-sm text-brand-700 underline">@{{ bot.username }}</a>
                            <span v-if="bot.shared" class="rounded-full bg-brand-50 px-2 py-0.5 text-xs font-medium text-brand-800">Общий бот сервиса</span>
                            <button v-if="bot.canManage" type="button" class="btn btn-danger ml-auto" @click="remove(bot)">Отключить</button>
                        </div>

                        <div v-if="bot.canManage">
                            <label :for="`bot-${bot.id}-url`" class="label">Ссылка мини-приложения</label>
                            <div class="flex gap-2">
                                <input :id="`bot-${bot.id}-url`" :value="bot.miniAppUrl" readonly class="input" @focus="$event.target.select()" />
                                <button type="button" class="btn shrink-0" @click="copy(bot.id, bot.miniAppUrl)">
                                    {{ copied === bot.id ? 'Скопировано' : 'Копировать' }}
                                </button>
                            </div>
                            <p class="mt-1 text-xs text-neutral-500">
                                <template v-if="bot.platform === 'telegram'">Вставьте её в @BotFather: бот → Bot Settings → Configure Mini App.</template>
                                <template v-else>Вставьте её в настройках бота на платформе MAX, в поле «Мини-приложение».</template>
                            </p>
                        </div>

                        <div v-if="bot.canManage">
                            <label :for="`bot-${bot.id}-form`" class="label">Форма по умолчанию</label>
                            <select
                                :id="`bot-${bot.id}-form`"
                                :value="bot.defaultFormId ?? ''"
                                class="input"
                                @change="setDefaultForm(bot, $event.target.value)"
                            >
                                <option value="">Не выбрана</option>
                                <option v-for="form in forms" :key="form.id" :value="form.id">{{ form.name }}</option>
                            </select>
                            <p class="mt-1 text-xs text-neutral-500">
                                Открывается по кнопке мини-приложения в чате с ботом. Ссылку на любую другую форму возьмите на её вкладке «Поделиться».
                            </p>
                        </div>
                        <p v-if="bot.shared && !bot.canManage" class="text-sm text-neutral-600">
                            Готов к работе, подключать ничего не нужно. Форма откроется в {{ platformLabel(bot.platform) }} под названием «{{ bot.name }}», имя подставится
                            из профиля, в заявке сохранится профиль человека. Писать людям от имени этого бота нельзя — для этого подключите своего.
                        </p>
                        <p v-if="!bot.canManage" class="text-sm text-neutral-600">
                            Чтобы открыть свою форму в этом боте, возьмите ссылку на вкладке «Поделиться» → «{{ platformLabel(bot.platform) }}» у нужной формы.
                        </p>
                    </li>
                </ul>
            </div>

            <aside v-if="canManage" class="card p-5 text-sm text-neutral-700" aria-labelledby="max-howto-title">
                <h2 id="max-howto-title" class="text-base font-semibold text-neutral-900">Как подключить</h2>
                <ol v-if="platform === 'telegram'" class="mt-3 flex list-decimal flex-col gap-3 pl-5">
                    <li>
                        Откройте в Telegram
                        <a href="https://t.me/BotFather" target="_blank" rel="noopener" class="text-brand-700 underline">@BotFather</a>
                        и создайте бота командой /newbot — или выберите готового в /mybots.
                    </li>
                    <li>Скопируйте токен бота (API Token) и вставьте его в поле «Подключить своего бота».</li>
                    <li>
                        Скопируйте здесь «Ссылку мини-приложения». В @BotFather: /mybots → ваш бот → Bot Settings → Configure Mini App → Enable Mini
                        App — и отправьте эту ссылку.
                    </li>
                    <li>Выберите форму по умолчанию.</li>
                    <li>Откройте форму → «Поделиться» → «Telegram» и скопируйте ссылку.</li>
                </ol>
                <ol v-else class="mt-3 flex list-decimal flex-col gap-3 pl-5">
                    <li>
                        Создайте чат-бота в MAX и откройте
                        <a href="https://business.max.ru/self" target="_blank" rel="noopener" class="text-brand-700 underline">платформу MAX для бизнеса</a>:
                        «Чат-боты» → ваш бот → ⋮ → «Настройки».
                    </li>
                    <li>Скопируйте «Токен доступа» и вставьте его в поле «Подключить бота».</li>
                    <li>
                        Скопируйте здесь «Ссылку мини-приложения» и вставьте её в настройках бота в раздел «Мини-приложение». Вид кнопки — «Открыть».
                        Нажмите «Сохранить».
                    </li>
                    <li>Выберите форму по умолчанию.</li>
                    <li>Откройте форму → «Поделиться» → «MAX» и скопируйте ссылку.</li>
                </ol>
                <p class="mt-4 rounded-md bg-neutral-50 p-3 text-neutral-600">
                    Проверка: перейдите по ссылке в мессенджере. Если в форме уже стоит ваше имя из профиля — всё подключено.
                </p>
            </aside>
        </div>
    </AppLayout>
</template>
