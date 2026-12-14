<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import api from '../../api';
import { isAdmin } from '../../auth';
import { errorMessage, formatDateTime } from '../../lib/format';
import { useForm } from '../../useForm';

const props = defineProps({
    form: { type: Object, required: true },
});

const webhookUrl = `/forms/${props.form.id}/webhook`;

// integrationId: null — заявки идут на собственный адрес формы, иначе — в интеграцию пространства.
const { fields, errors, message, submitting, submit } = useForm({ url: '', onCompleted: true, onMissed: true, integrationId: null });
const integrations = ref([]);
const integration = computed(() => integrations.value.find((item) => item.id === fields.integrationId) ?? null);
const secret = ref('');
const loaded = ref(false);
const notice = ref('');
const testing = ref(false);
const testResult = ref(null);
const deliveries = reactive({ items: [], page: 1, lastPage: 1, opened: null, error: '' });

const EVENT_LABELS = { 'lead.completed': 'Новая заявка', 'lead.missed': 'Упущенная заявка', test: 'Проверка' };

const SAMPLE = `{
  "event": "lead.completed",
  "sentAt": "2026-12-03T12:00:00+00:00",
  "form": { "id": "…", "name": "Лид-форма", "title": "Запись", "owner": { "name": "Иван", "email": "ivan@company.ru" } },
  "lead": {
    "id": "…",
    "status": "completed",
    "createdAt": "…", "completedAt": "…", "missedAt": null,
    "started": true,
    "stoppedAt": null,
    "contacts": { "firstName": "Иван", "phone": "+79990000000", "email": "ivan@example.com" },
    "answers": [{ "blockId": "…", "question": "Как дела?", "options": ["Хорошо"], "freeText": "" }],
    "fields": [{ "blockId": "…", "type": "InputFirstName", "label": "Имя", "value": "Иван" }],
    "source": "vk.com",
    "max": null,
    "utm": { "source": "vk", "medium": "cpc", "campaign": null, "content": null, "term": null },
    "referrer": "…", "pageUrl": "…", "ip": "…", "userAgent": "…",
    "device": { "platform": "Смартфон", "os": "iOS", "browser": "Safari" },
    "locale": "ru-RU", "timezone": "Europe/Moscow"
  }
}`;

const VERIFY = `$body = file_get_contents('php://input');
$expected = 'sha256=' . hash_hmac('sha256', $body, $secret);

if (! hash_equals($expected, $_SERVER['HTTP_X_LEADFORM_SIGNATURE'] ?? '')) {
    http_response_code(401);
    exit;
}`;

onMounted(async () => {
    try {
        apply((await api.get(webhookUrl)).data);
        loaded.value = true;
        await loadDeliveries();
    } catch (error) {
        message.value = errorMessage(error);
    }
});

function apply(settings) {
    fields.url = settings.url ?? '';
    fields.onCompleted = settings.onCompleted;
    fields.onMissed = settings.onMissed;
    fields.integrationId = settings.integrationId;
    integrations.value = settings.integrations;
    secret.value = settings.secret;
}

async function save(extra = {}) {
    notice.value = '';
    const ok = await submit(async (payload) => apply((await api.put(webhookUrl, { ...payload, url: payload.url.trim() || null, ...extra })).data));

    if (ok) {
        notice.value = 'Настройки сохранены.';
    }
}

function regenerate() {
    if (confirm('Выпустить новый секрет? Подпись со старым секретом перестанет совпадать.')) {
        save({ regenerateSecret: true });
    }
}

async function sendTest() {
    testing.value = true;
    testResult.value = null;
    notice.value = '';
    message.value = '';

    try {
        testResult.value = (await api.post(`${webhookUrl}/test`)).data.data;
        await loadDeliveries();
    } catch (error) {
        message.value = errorMessage(error);
    } finally {
        testing.value = false;
    }
}

async function loadDeliveries() {
    deliveries.error = '';

    try {
        const { data } = await api.get(`${webhookUrl}/deliveries`, { params: { page: deliveries.page } });
        deliveries.items = data.data;
        deliveries.lastPage = data.meta.last_page;
    } catch (error) {
        deliveries.error = errorMessage(error);
    }
}

async function retry(delivery) {
    try {
        await api.post(`${webhookUrl}/deliveries/${delivery.id}/retry`);
        notice.value = 'Повторная отправка поставлена в очередь.';
        setTimeout(loadDeliveries, 2000);
    } catch (error) {
        deliveries.error = errorMessage(error);
    }
}

function changePage(shift) {
    deliveries.page += shift;
    loadDeliveries();
}
</script>

<template>
    <div class="grid items-start gap-6 lg:grid-cols-2">
        <div class="flex min-w-0 flex-col gap-6">
            <form class="card flex flex-col gap-4 p-5" novalidate @submit.prevent="save()">
                <h2 class="text-base font-semibold text-neutral-900">Webhook</h2>
                <p class="text-sm text-neutral-600">Заявки отправляются POST-запросом в формате JSON на адрес вашей CRM.</p>

                <p v-if="message" role="alert" class="rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">{{ message }}</p>
                <p v-if="notice" role="status" class="rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ notice }}</p>

                <div v-if="integrations.length">
                    <label for="webhook-target" class="label">Куда отправлять</label>
                    <select id="webhook-target" v-model="fields.integrationId" :disabled="!loaded" class="input">
                        <option :value="null">На свой адрес</option>
                        <option v-for="item in integrations" :key="item.id" :value="item.id">Интеграция пространства: {{ item.name }}</option>
                    </select>
                    <p v-if="integration" class="mt-1 text-xs text-neutral-500">
                        Адрес и секрет подписи «{{ integration.name }}» настроил админ пространства — вводить их не нужно.
                        <RouterLink v-if="isAdmin" :to="{ name: 'integrations' }" class="text-brand-700 underline">Открыть интеграции</RouterLink>
                    </p>
                </div>
                <p v-else-if="isAdmin" class="text-xs text-neutral-500">
                    Чтобы не вводить адрес в каждой форме, заведите его один раз в разделе
                    <RouterLink :to="{ name: 'integrations' }" class="text-brand-700 underline">«Интеграции»</RouterLink> — участники выберут его из списка.
                </p>

                <div v-if="!integration">
                    <label for="webhook-url" class="label">Адрес</label>
                    <input
                        id="webhook-url"
                        v-model="fields.url"
                        type="url"
                        inputmode="url"
                        maxlength="2048"
                        placeholder="https://crm.example.com/api/leads"
                        :disabled="!loaded"
                        :aria-invalid="Boolean(errors.url)"
                        :aria-describedby="errors.url ? 'webhook-url-error' : null"
                        class="input"
                        :class="errors.url ? 'border-red-500' : ''"
                    />
                    <p v-if="errors.url" id="webhook-url-error" class="mt-1 text-sm text-red-600">{{ errors.url[0] }}</p>
                    <p v-else class="mt-1 text-xs text-neutral-500">Оставьте пустым, чтобы отключить отправку.</p>
                </div>

                <fieldset class="flex flex-col gap-2 text-sm text-neutral-700">
                    <legend class="label">События</legend>
                    <label class="flex items-center gap-2">
                        <input v-model="fields.onCompleted" type="checkbox" class="size-4 rounded border-neutral-300" />
                        Новая заявка — форма отправлена
                    </label>
                    <label class="flex items-start gap-2">
                        <input v-model="fields.onMissed" type="checkbox" class="mt-0.5 size-4 rounded border-neutral-300" />
                        <span>
                            Упущенная заявка
                            <span class="block text-xs text-neutral-500">Посетитель начал заполнять форму, но не отправил её в течение 30 минут.</span>
                        </span>
                    </label>
                </fieldset>

                <div class="flex flex-wrap gap-2">
                    <button type="submit" class="btn btn-primary" :disabled="submitting || !loaded">{{ submitting ? 'Сохраняем…' : 'Сохранить' }}</button>
                    <button type="button" class="btn" :disabled="testing || !loaded" @click="sendTest">{{ testing ? 'Отправляем…' : 'Отправить тестовую заявку' }}</button>
                </div>

                <div v-if="testResult" class="rounded-md border px-3 py-2 text-sm" :class="testResult.isDelivered ? 'border-green-200 bg-green-50 text-green-800' : 'border-red-200 bg-red-50 text-red-700'" role="status">
                    <p class="font-medium">
                        {{ testResult.isDelivered ? `Доставлено, код ответа ${testResult.statusCode}` : (testResult.error ?? 'Не доставлено') }}
                    </p>
                    <pre v-if="testResult.responseBody" class="mt-1 max-h-32 overflow-auto whitespace-pre-wrap text-xs">{{ testResult.responseBody }}</pre>
                </div>
            </form>

            <section class="card flex flex-col gap-3 p-5">
                <h2 class="text-base font-semibold text-neutral-900">Журнал отправок</h2>
                <p v-if="deliveries.error" role="alert" class="text-sm text-red-600">{{ deliveries.error }}</p>
                <p v-if="!deliveries.items.length" class="text-sm text-neutral-500">Отправок пока не было.</p>
                <ul v-else class="flex flex-col divide-y divide-neutral-200">
                    <li v-for="delivery in deliveries.items" :key="delivery.id" class="flex flex-col gap-2 py-3 text-sm">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full px-2 py-0.5 text-xs font-medium" :class="delivery.isDelivered ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-700'">
                                {{ delivery.isDelivered ? 'Доставлено' : delivery.attempts ? 'Ошибка' : 'В очереди' }}
                            </span>
                            <span class="font-medium text-neutral-900">{{ EVENT_LABELS[delivery.event] }}</span>
                            <span class="text-neutral-500">{{ formatDateTime(delivery.createdAt) }}</span>
                            <span v-if="delivery.statusCode" class="text-neutral-500">код {{ delivery.statusCode }}</span>
                            <span v-if="delivery.attempts > 1" class="text-neutral-500">попыток: {{ delivery.attempts }}</span>
                            <span class="ml-auto flex gap-2">
                                <button type="button" class="btn" :aria-expanded="deliveries.opened === delivery.id" @click="deliveries.opened = deliveries.opened === delivery.id ? null : delivery.id">
                                    {{ deliveries.opened === delivery.id ? 'Скрыть' : 'Детали' }}
                                </button>
                                <button v-if="!delivery.isDelivered" type="button" class="btn" @click="retry(delivery)">Повторить</button>
                            </span>
                        </div>
                        <p v-if="delivery.error" class="text-red-600">{{ delivery.error }}</p>
                        <div v-if="deliveries.opened === delivery.id" class="flex flex-col gap-2">
                            <p class="break-all text-xs text-neutral-500">{{ delivery.url ?? `Интеграция пространства: ${delivery.integration}` }}</p>
                            <pre class="max-h-64 overflow-auto rounded bg-neutral-100 p-2 text-xs">{{ JSON.stringify(delivery.payload, null, 2) }}</pre>
                            <pre v-if="delivery.responseBody" class="max-h-32 overflow-auto rounded bg-neutral-100 p-2 text-xs">{{ delivery.responseBody }}</pre>
                        </div>
                    </li>
                </ul>
                <nav v-if="deliveries.lastPage > 1" class="flex items-center gap-3 text-sm" aria-label="Страницы журнала">
                    <button type="button" class="btn" :disabled="deliveries.page <= 1" @click="changePage(-1)">Назад</button>
                    <span class="text-neutral-600">{{ deliveries.page }} из {{ deliveries.lastPage }}</span>
                    <button type="button" class="btn" :disabled="deliveries.page >= deliveries.lastPage" @click="changePage(1)">Вперёд</button>
                </nav>
            </section>
        </div>

        <section class="card flex min-w-0 flex-col gap-3 p-5 text-sm text-neutral-700">
            <h2 class="text-base font-semibold text-neutral-900">Как принять заявку</h2>
            <p>
                Ответьте кодом 2xx в течение 10 секунд. При ошибке или таймауте запрос повторяется до 5 раз с нарастающей паузой (10 с, 1 мин, 5 мин,
                15 мин). Перенаправления не выполняются.
            </p>
            <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
                <dt><code class="rounded bg-neutral-100 px-1">X-LeadForm-Event</code></dt>
                <dd>lead.completed, lead.missed или test</dd>
                <dt><code class="rounded bg-neutral-100 px-1">X-LeadForm-Delivery</code></dt>
                <dd>id отправки — по нему удобно отсекать повторы</dd>
                <dt><code class="rounded bg-neutral-100 px-1">X-LeadForm-Signature</code></dt>
                <dd>sha256=HMAC тела запроса с секретом формы</dd>
            </dl>

            <div v-if="!integration">
                <span class="label">Секрет подписи</span>
                <div class="flex gap-2">
                    <input :value="secret" readonly aria-label="Секрет подписи" class="input font-mono text-xs" @focus="$event.target.select()" />
                    <button type="button" class="btn shrink-0" :disabled="!loaded || submitting" @click="regenerate">Перевыпустить</button>
                </div>
            </div>
            <p v-else class="rounded-md bg-neutral-50 p-3">
                Запросы подписаны секретом интеграции «{{ integration.name }}». Его знает админ пространства — он указан в разделе «Интеграции».
            </p>

            <h3 class="mt-2 font-medium text-neutral-900">Проверка подписи (PHP)</h3>
            <pre class="overflow-auto rounded bg-neutral-100 p-3 text-xs">{{ VERIFY }}</pre>

            <h3 class="mt-2 font-medium text-neutral-900">Упущенные заявки</h3>
            <p>
                В событии <code class="rounded bg-neutral-100 px-1">lead.missed</code> поле
                <code class="rounded bg-neutral-100 px-1">stoppedAt</code> — это
                <code class="rounded bg-neutral-100 px-1">{ "blockId", "label" }</code> поля, на котором человек остановился, или null, если он
                заполнил всё и не нажал кнопку. Если форма открыта в чат-боте MAX, в <code class="rounded bg-neutral-100 px-1">max</code> приходят
                <code class="rounded bg-neutral-100 px-1">userId</code> и <code class="rounded bg-neutral-100 px-1">chatId</code> — по ним бот может
                написать человеку. <code class="rounded bg-neutral-100 px-1">"started": false</code> значит, что он открыл форму и ничего не ввёл.
            </p>

            <h3 class="mt-2 font-medium text-neutral-900">Тело запроса</h3>
            <pre class="max-h-112 overflow-auto rounded bg-neutral-100 p-3 text-xs">{{ SAMPLE }}</pre>
        </section>
    </div>
</template>
