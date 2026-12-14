<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import api from '../api';
import { auth } from '../auth';
import TariffUsage from '../components/TariffUsage.vue';
import AppLayout from '../layouts/AppLayout.vue';
import { trackStep } from '../lib/events';
import { errorMessage, formatDate, formatMoney, plural } from '../lib/format';

const STATUS_LABELS = {
    pending: { label: 'Ожидает оплаты', class: 'bg-amber-100 text-amber-800' },
    paid: { label: 'Оплачен', class: 'bg-green-100 text-green-800' },
    canceled: { label: 'Отменён', class: 'bg-neutral-200 text-neutral-700' },
};

const tariff = ref(null);
const loading = ref(true);
const message = ref('');
const days = ref(30);
const busy = ref(false);
const checking = ref(false);
const route = useRoute();
const router = useRouter();
const invoicePlan = ref(null);
const invoiceDialog = ref(null);
const invoiceError = ref('');
const buyer = reactive({ name: '', inn: '', kpp: '', address: '' });
const lookup = reactive({ busy: false, note: '', found: false });
let checkTimer = null;

const periods = computed(() => tariff.value?.plans[1]?.prices.map((price) => ({ days: price.days, discount: price.discountPercent })) ?? []);
const paidPlans = computed(() => tariff.value?.plans.filter((plan) => !plan.isFree) ?? []);
const invoicePlanName = computed(() => tariff.value?.plans.find((plan) => plan.code === tariff.value.invoicePlan)?.name);
const freePlan = computed(() => tariff.value?.plans.find((plan) => plan.isFree));

onMounted(async () => {
    trackStep('tariff_opened');
    await load();

    if (route.query.payment) {
        await checkPayment(String(route.query.payment), 20);
    }
});

onBeforeUnmount(() => clearTimeout(checkTimer));

/** После возврата из банка ждём, пока ЮKassa подтвердит оплату: СБП проводит её за несколько секунд. */
async function checkPayment(id, attemptsLeft) {
    checking.value = true;

    try {
        const { data } = await api.post(`/workspace/tariff/payments/${id}/sync`);

        if (data.data.status === 'pending' && attemptsLeft > 1) {
            checkTimer = setTimeout(() => checkPayment(id, attemptsLeft - 1), 3000);

            return;
        }
    } catch {
        // Платёж всё равно сверится по уведомлению ЮKassa — здесь достаточно показать текущее состояние.
    }

    checking.value = false;
    router.replace({ query: {} });
    await load();
}

async function load() {
    try {
        tariff.value = (await api.get('/workspace/tariff')).data;
    } catch (error) {
        message.value = errorMessage(error, 'Не удалось загрузить тариф.');
    } finally {
        loading.value = false;
    }
}

async function run(action, fallback) {
    if (busy.value) {
        return;
    }

    busy.value = true;
    message.value = '';

    try {
        await action();
        await load();
    } catch (error) {
        message.value = errorMessage(error, fallback);
    } finally {
        busy.value = false;
    }
}

const priceOf = (plan) => plan.prices.find((price) => price.days === days.value);
const isCurrent = (plan) => plan.code === tariff.value.plan.code;

function request(plan) {
    return run(async () => {
        const { data } = await api.post('/workspace/tariff/payments', { plan: plan.code, days: days.value });

        if (data.data.confirmationUrl) {
            window.location.assign(data.data.confirmationUrl);
        }
    }, 'Не удалось создать запрос на оплату.');
}

/** Счёт для юрлица или ИП: реквизиты плательщика подставляются из прошлого счёта. */
async function openInvoice(plan) {
    Object.assign(buyer, { name: '', inn: '', kpp: '', address: '', ...tariff.value.billingDetails });
    Object.assign(lookup, { busy: false, note: '', found: false });
    invoicePlan.value = plan;
    invoiceError.value = '';
    await nextTick();
    invoiceDialog.value.showModal();
}

/** Как только введён ИНН целиком, остальные реквизиты подставляются из ЕГРЮЛ/ЕГРИП. */
async function findCompany() {
    const inn = buyer.inn.trim();

    Object.assign(lookup, { busy: false, note: '', found: false });

    if (!tariff.value.companyLookup || !/^(\d{10}|\d{12})$/.test(inn)) {
        return;
    }

    lookup.busy = true;

    try {
        const { data } = await api.get('/workspace/tariff/company', { params: { inn } });

        if (buyer.inn.trim() !== inn) {
            return;
        }

        Object.assign(buyer, { name: data.name, kpp: data.kpp ?? '', address: data.address ?? '' });
        Object.assign(lookup, { busy: false, found: true, note: 'Реквизиты подставили по ИНН — проверьте их.' });
    } catch (error) {
        if (buyer.inn.trim() === inn) {
            Object.assign(lookup, { busy: false, note: errorMessage(error, 'Не удалось найти реквизиты по ИНН. Заполните их вручную.') });
        }
    }
}

async function requestInvoice() {
    if (busy.value || lookup.busy) {
        return;
    }

    busy.value = true;
    invoiceError.value = '';

    try {
        await api.post('/workspace/tariff/payments', {
            plan: invoicePlan.value.code,
            days: days.value,
            byInvoice: true,
            buyer: { name: buyer.name, inn: buyer.inn.trim(), kpp: buyer.kpp.trim() || null, address: buyer.address || null },
        });
        invoiceDialog.value.close();
        await load();
        await nextTick();
        document.getElementById('pending-title')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    } catch (error) {
        invoiceError.value = errorMessage(error, 'Не удалось выставить счёт.');
    } finally {
        busy.value = false;
    }
}

function cancelRequest() {
    return run(() => api.delete(`/workspace/tariff/payments/${tariff.value.pendingPayment.id}`), 'Не удалось отменить запрос.');
}

function cancelSubscription() {
    const text =
        `Отказаться от тарифа «${tariff.value.plan.name}»?\n\n` +
        (tariff.value.isFirst
            ? `Сразу начнут действовать лимиты тарифа «${freePlan.value.name}». `
            : 'Формы этого пространства сразу перестанут принимать заявки. ') +
        'Деньги за неиспользованную часть периода не возвращаются.';

    if (confirm(text)) {
        return run(() => api.post('/workspace/tariff/cancel'), 'Не удалось отменить тариф.');
    }
}

function limitText(value, one, few, many) {
    return value === null ? 'без ограничений' : plural(value, one, few, many);
}
</script>

<template>
    <AppLayout>
        <h1 class="text-3xl font-extrabold tracking-tight text-neutral-950">Тариф</h1>
        <p class="mt-2 max-w-2xl text-neutral-600">
            Тариф действует на всё пространство «{{ auth.user?.workspace?.name }}»: лимиты общие для всех участников и их форм.
        </p>

        <p v-if="message" role="alert" class="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">{{ message }}</p>
        <p v-if="loading" class="mt-6 text-neutral-500" role="status">Загрузка…</p>

        <template v-if="tariff">
            <section class="card mt-6 p-5" aria-labelledby="current-plan-title">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <p class="text-sm text-neutral-500">Текущий тариф</p>
                        <h2 id="current-plan-title" class="text-2xl font-bold text-neutral-950">{{ tariff.plan.name }}</h2>
                        <p class="mt-1 text-sm text-neutral-600">
                            <template v-if="tariff.subscription">
                                Оплачен до {{ formatDate(tariff.subscription.expiresAt) }} — осталось {{ plural(tariff.subscription.daysLeft, 'день', 'дня', 'дней') }}.
                                <template v-if="tariff.isFirst">Потом включится «{{ freePlan.name }}».</template>
                                <template v-else>Потом формы перестанут принимать заявки, пока тариф не продлён.</template>
                            </template>
                            <template v-else-if="tariff.plan.code === 'none'">
                                Бесплатный тариф «{{ freePlan.name }}» действует только в вашем первом пространстве. Здесь формы и заявки заработают после
                                оплаты любого тарифа ниже.
                            </template>
                            <template v-else>Бесплатный, без срока действия.</template>
                        </p>
                    </div>
                    <button v-if="tariff.subscription && tariff.canManage" type="button" class="btn" :disabled="busy" @click="cancelSubscription">
                        Отказаться от тарифа
                    </button>
                </div>

                <div class="mt-5 grid gap-5 sm:grid-cols-2">
                    <TariffUsage label="Активные формы" :used="tariff.usage.forms" :limit="tariff.plan.maxForms" hint="Формы в архиве в лимит не входят." />
                    <TariffUsage
                        label="Заявки за 30 дней"
                        :used="tariff.usage.leads"
                        :limit="tariff.plan.maxLeads"
                        :hint="`Упущенные заявки лимит не расходуют. Счётчик обнулится ${formatDate(tariff.period.endsAt)}`"
                    />
                </div>

                <p v-if="tariff.usage.lockedLeads" class="mt-5 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900" role="status">
                    {{ plural(tariff.usage.lockedLeads, 'заявка пришла', 'заявки пришли', 'заявок пришло') }} сверх лимита. Они сохранены, но контакты скрыты и
                    в CRM не отправлены. После перехода на тариф с большим лимитом они откроются и уйдут в CRM.
                </p>
            </section>

            <section v-if="tariff.pendingPayment" class="mt-6 rounded-xl border border-brand-200 bg-brand-50 p-5" role="status" aria-labelledby="pending-title">
                <h2 id="pending-title" class="font-semibold text-neutral-900">
                    Ждём оплату: «{{ tariff.pendingPayment.planName }}» на {{ plural(tariff.pendingPayment.periodDays, 'день', 'дня', 'дней') }} —
                    {{ formatMoney(tariff.pendingPayment.amount) }}
                </h2>
                <p v-if="checking" class="mt-2 text-sm text-neutral-700">Проверяем оплату — это занимает несколько секунд…</p>
                <p v-else-if="tariff.pendingPayment.invoiceUrl" class="mt-2 text-sm text-neutral-700">
                    Счёт № {{ tariff.pendingPayment.invoiceNumber }} выставлен. Оплатите его с расчётного счёта и укажите номер счёта в назначении платежа —
                    тариф включится, когда деньги поступят: обычно на следующий рабочий день.
                </p>
                <p v-else-if="tariff.pendingPayment.confirmationUrl" class="mt-2 text-sm text-neutral-700">
                    Оплата по СБП: откроется страница с QR-кодом и выбором банка. Тариф включится сразу после оплаты.
                </p>
                <p v-else class="mt-2 text-sm text-neutral-700">
                    Тариф включится, как только мы подтвердим оплату.
                    <template v-if="tariff.paymentContact">Чтобы получить счёт, напишите нам: {{ tariff.paymentContact }}.</template>
                    <template v-else>Мы свяжемся с вами по почте {{ auth.user?.email }} и пришлём счёт.</template>
                </p>
                <div class="mt-4 flex flex-wrap gap-2">
                    <a v-if="tariff.pendingPayment.confirmationUrl" :href="tariff.pendingPayment.confirmationUrl" class="btn btn-primary">Оплатить по СБП</a>
                    <a v-if="tariff.pendingPayment.invoiceUrl" :href="tariff.pendingPayment.invoiceUrl" target="_blank" class="btn btn-primary">Открыть счёт</a>
                    <button type="button" class="btn" :disabled="busy" @click="cancelRequest">Отменить запрос</button>
                </div>
            </section>

            <section class="mt-8" aria-labelledby="plans-title">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="plans-title" class="text-xl font-bold text-neutral-950">Все тарифы</h2>
                    <div class="flex rounded-md border border-neutral-300 bg-white p-0.5 text-sm" role="group" aria-label="Период оплаты">
                        <button
                            v-for="period in periods"
                            :key="period.days"
                            type="button"
                            :aria-pressed="days === period.days"
                            class="rounded px-3 py-1.5"
                            :class="days === period.days ? 'bg-brand-600 text-white' : 'text-neutral-700 hover:bg-neutral-100'"
                            @click="days = period.days"
                        >
                            {{ period.days }} дней<template v-if="period.discount"> · −{{ period.discount }}%</template>
                        </button>
                    </div>
                </div>

                <p v-if="!tariff.canManage" class="mt-3 text-sm text-neutral-600">Сменить тариф может админ пространства.</p>

                <ul class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <li
                        v-for="plan in paidPlans"
                        :key="plan.code"
                        class="card flex flex-col p-5"
                        :class="isCurrent(plan) ? 'border-brand-600 ring-1 ring-brand-600' : ''"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="text-lg font-bold text-neutral-950">{{ plan.name }}</h3>
                            <span v-if="isCurrent(plan)" class="rounded-full bg-brand-50 px-2 py-0.5 text-xs font-medium text-brand-800">Текущий</span>
                        </div>

                        <p class="mt-3">
                            <span class="text-2xl font-bold text-neutral-950 tabular-nums">{{ formatMoney(priceOf(plan).per30Days) }}</span>
                            <span class="text-sm text-neutral-500"> за 30 дней</span>
                        </p>
                        <p v-if="priceOf(plan).days !== 30" class="text-sm text-neutral-600">
                            {{ formatMoney(priceOf(plan).total) }} за {{ priceOf(plan).days }} дней, экономия {{ formatMoney(priceOf(plan).savingsTotal) }}
                        </p>

                        <dl class="mt-4 flex flex-col gap-1.5 text-sm">
                            <div class="flex justify-between gap-3">
                                <dt class="text-neutral-600">Активные формы</dt>
                                <dd class="font-medium text-neutral-900">{{ limitText(plan.maxForms, 'форма', 'формы', 'форм') }}</dd>
                            </div>
                            <div class="flex justify-between gap-3">
                                <dt class="text-neutral-600">Заявки за 30 дней</dt>
                                <dd class="font-medium text-neutral-900">{{ limitText(plan.maxLeads, 'заявка', 'заявки', 'заявок') }}</dd>
                            </div>
                        </dl>

                        <p v-if="priceOf(plan).credit" class="mt-3 text-xs text-neutral-600">
                            Остаток текущего тарифа засчитаем: −{{ formatMoney(priceOf(plan).credit) }}, к оплате {{ formatMoney(priceOf(plan).amountDue) }}.
                        </p>
                        <p v-else-if="isCurrent(plan)" class="mt-3 text-xs text-neutral-600">Новый срок добавится к уже оплаченному.</p>
                        <div class="mt-auto" />

                        <button
                            v-if="tariff.canManage"
                            type="button"
                            class="btn mt-4 py-2"
                            :class="isCurrent(plan) ? '' : 'btn-primary'"
                            :disabled="busy"
                            @click="request(plan)"
                        >
                            {{ isCurrent(plan) ? 'Продлить' : 'Подключить' }}
                        </button>
                        <button
                            v-if="tariff.canManage && tariff.invoicePlan === plan.code && priceOf(plan).amountDue > 0"
                            type="button"
                            class="mt-2 text-sm text-brand-700 underline underline-offset-2 hover:text-brand-800"
                            :disabled="busy"
                            @click="openInvoice(plan)"
                        >
                            Оплатить по счёту
                        </button>
                    </li>
                </ul>

                <p v-if="tariff.canManage && invoicePlanName" class="mt-4 text-sm text-neutral-600">
                    Юрлицам и ИП: тариф «{{ invoicePlanName }}» можно оплатить по счёту с расчётного счёта — счёт формируется сразу.
                </p>
                <p class="mt-2 text-sm text-neutral-600">
                    Без оплаты действует тариф «{{ freePlan.name }}»: {{ limitText(freePlan.maxForms, 'активная форма', 'активные формы', 'активных форм') }} и
                    {{ limitText(freePlan.maxLeads, 'заявка', 'заявки', 'заявок') }} за 30 дней.
                </p>
            </section>

            <section v-if="tariff.canManage" class="mt-8" aria-labelledby="payments-title">
                <h2 id="payments-title" class="text-xl font-bold text-neutral-950">История платежей</h2>
                <p v-if="!tariff.payments.length" class="mt-3 text-sm text-neutral-500">Платежей пока не было.</p>
                <div v-else class="card mt-4 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="border-b border-neutral-200 text-left text-neutral-500">
                            <tr>
                                <th scope="col" class="px-5 py-3 font-medium">Дата</th>
                                <th scope="col" class="px-3 py-3 font-medium">Тариф</th>
                                <th scope="col" class="px-3 py-3 font-medium">Срок</th>
                                <th scope="col" class="px-3 py-3 text-right font-medium">Сумма</th>
                                <th scope="col" class="px-5 py-3 font-medium">Статус</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-neutral-200">
                            <tr v-for="payment in tariff.payments" :key="payment.id">
                                <td class="px-5 py-3 text-neutral-700">{{ formatDate(payment.paidAt ?? payment.createdAt) }}</td>
                                <td class="px-3 py-3 font-medium text-neutral-900">
                                    {{ payment.planName }}
                                    <a
                                        v-if="payment.invoiceUrl"
                                        :href="payment.invoiceUrl"
                                        target="_blank"
                                        class="block text-xs font-normal text-brand-700 underline underline-offset-2"
                                    >
                                        Счёт № {{ payment.invoiceNumber }}
                                    </a>
                                </td>
                                <td class="px-3 py-3 text-neutral-700">{{ plural(payment.periodDays, 'день', 'дня', 'дней') }}</td>
                                <td class="px-3 py-3 text-right text-neutral-900 tabular-nums">{{ formatMoney(payment.amount) }}</td>
                                <td class="px-5 py-3">
                                    <span class="rounded-full px-2 py-0.5 text-xs font-medium" :class="STATUS_LABELS[payment.status].class">
                                        {{ STATUS_LABELS[payment.status].label }}
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <dialog
                ref="invoiceDialog"
                class="m-auto w-full max-w-md rounded-xl p-6 backdrop:bg-neutral-950/50"
                aria-labelledby="invoice-title"
                @close="invoicePlan = null"
            >
                <form v-if="invoicePlan" @submit.prevent="requestInvoice">
                    <h2 id="invoice-title" class="text-xl font-bold text-neutral-950">Счёт на оплату</h2>
                    <p class="mt-1 text-sm text-neutral-600">
                        «{{ invoicePlan.name }}» на {{ days }} дней — {{ formatMoney(priceOf(invoicePlan).amountDue) }}. Укажите, на кого выставить счёт.
                    </p>

                    <label for="buyer-inn" class="label mt-4">ИНН организации или ИП</label>
                    <input
                        id="buyer-inn"
                        v-model="buyer.inn"
                        class="input"
                        inputmode="numeric"
                        pattern="\d{10}|\d{12}"
                        title="10 или 12 цифр"
                        aria-describedby="buyer-inn-note"
                        required
                        @input="findCompany"
                    />
                    <p id="buyer-inn-note" class="mt-1 text-xs" :class="lookup.found || lookup.busy ? 'text-neutral-600' : 'text-amber-800'" role="status">
                        <template v-if="lookup.busy">Ищем реквизиты…</template>
                        <template v-else-if="lookup.note">{{ lookup.note }}</template>
                        <template v-else-if="tariff.companyLookup && !buyer.name">Введите ИНН — название, КПП и адрес подставим сами.</template>
                    </p>

                    <label for="buyer-name" class="label mt-3">Название</label>
                    <input id="buyer-name" v-model="buyer.name" class="input" maxlength="255" placeholder="ООО «Ромашка»" autocomplete="organization" required />

                    <label for="buyer-kpp" class="label mt-3">КПП <span class="font-normal text-neutral-500">— если есть</span></label>
                    <input id="buyer-kpp" v-model="buyer.kpp" class="input" inputmode="numeric" pattern="\d{9}" title="9 цифр" />

                    <label for="buyer-address" class="label mt-3">Юридический адрес <span class="font-normal text-neutral-500">— необязательно</span></label>
                    <input id="buyer-address" v-model="buyer.address" class="input" maxlength="500" autocomplete="street-address" />

                    <p v-if="invoiceError" role="alert" class="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">{{ invoiceError }}</p>

                    <div class="mt-5 flex flex-wrap justify-end gap-2">
                        <button type="button" class="btn" @click="invoiceDialog.close()">Отмена</button>
                        <button type="submit" class="btn btn-primary" :disabled="busy">Выставить счёт</button>
                    </div>
                </form>
            </dialog>
        </template>
    </AppLayout>
</template>
