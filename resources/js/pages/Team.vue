<script setup>
import { onMounted, reactive, ref } from 'vue';
import api from '../api';
import { auth } from '../auth';
import AppLayout from '../layouts/AppLayout.vue';
import { errorMessage, formatDate } from '../lib/format';

const ROLES = [
    { code: 'member', label: 'Пользователь', hint: 'видит только свои формы' },
    { code: 'admin', label: 'Админ', hint: 'видит все формы, управляет командой и ботами' },
];

const users = ref([]);
const loading = ref(true);
const message = ref('');

const invite = reactive({ email: '', role: 'member' });
const inviteError = ref('');
const creating = ref(false);

// Пароль показывается один раз — сразу после создания пользователя или сброса.
const issued = ref(null);
const copied = ref(false);
const rolesVersion = ref(0);

onMounted(async () => {
    try {
        users.value = (await api.get('/workspace/users')).data.data;
    } catch (error) {
        message.value = errorMessage(error, 'Не удалось загрузить участников.');
    } finally {
        loading.value = false;
    }
});

function showPassword(user, password, reason) {
    issued.value = { email: user.email, password, reason };
    copied.value = false;
}

async function createUser() {
    if (creating.value || !invite.email.trim()) {
        return;
    }

    creating.value = true;
    inviteError.value = '';

    try {
        const { data } = await api.post('/workspace/users', { email: invite.email.trim().toLowerCase(), role: invite.role });
        users.value.push(data.data);
        showPassword(data.data, data.password, 'created');
        invite.email = '';
        invite.role = 'member';
    } catch (error) {
        inviteError.value = errorMessage(error, 'Не удалось создать пользователя.');
    } finally {
        creating.value = false;
    }
}

async function changeRole(user, role) {
    message.value = '';

    try {
        const { data } = await api.patch(`/workspace/users/${user.id}`, { role });
        Object.assign(user, data.data);
    } catch (error) {
        message.value = errorMessage(error, 'Не удалось изменить роль.');
        // Перерисовываем список выбора, чтобы он снова показывал действующую роль.
        rolesVersion.value++;
    }
}

async function resetPassword(user) {
    if (!confirm(`Выдать ${user.email} новый пароль? Старый перестанет работать, а человек выйдет из системы на всех устройствах.`)) {
        return;
    }

    message.value = '';

    try {
        const { data } = await api.post(`/workspace/users/${user.id}/password`);
        showPassword(user, data.password, 'reset');
    } catch (error) {
        message.value = errorMessage(error, 'Не удалось сбросить пароль.');
    }
}

async function copyCredentials() {
    try {
        await navigator.clipboard.writeText(`Вход: ${location.origin}/login\nПочта: ${issued.value.email}\nПароль: ${issued.value.password}`);
        copied.value = true;
    } catch {
        copied.value = false;
    }
}

const isSelf = (user) => user.id === auth.user?.id;
</script>

<template>
    <AppLayout>
        <h1 class="text-3xl font-extrabold tracking-tight text-neutral-950">Команда</h1>
        <p class="mt-2 max-w-2xl text-neutral-600">
            Участники пространства «{{ auth.user?.workspace?.name }}». Пользователь работает только со своими формами, админ видит и правит формы
            всех, создаёт участников и подключает чат-ботов.
        </p>

        <p v-if="message" role="alert" class="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">{{ message }}</p>

        <section v-if="issued" class="mt-6 max-w-3xl rounded-xl border border-brand-200 bg-brand-50 p-5" role="status" aria-labelledby="issued-title">
            <h2 id="issued-title" class="font-semibold text-neutral-900">
                {{ issued.reason === 'created' ? 'Пользователь создан' : 'Пароль обновлён' }} — передайте данные для входа
            </h2>
            <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                <dt class="text-neutral-600">Почта</dt>
                <dd class="font-medium text-neutral-900">{{ issued.email }}</dd>
                <dt class="text-neutral-600">Пароль</dt>
                <dd><code class="rounded bg-white px-2 py-0.5 text-base font-medium text-neutral-900 ring-1 ring-brand-200">{{ issued.password }}</code></dd>
            </dl>
            <p class="mt-3 text-sm text-neutral-700">Пароль показывается один раз. Если закрыть это сообщение, узнать его будет нельзя — только сбросить.</p>
            <div class="mt-4 flex gap-2">
                <button type="button" class="btn btn-primary" @click="copyCredentials">{{ copied ? 'Скопировано' : 'Копировать данные для входа' }}</button>
                <button type="button" class="btn" @click="issued = null">Я сохранил пароль</button>
            </div>
        </section>

        <form class="card mt-6 flex max-w-3xl flex-col gap-3 p-5" novalidate @submit.prevent="createUser">
            <h2 class="text-base font-semibold text-neutral-900">Добавить пользователя</h2>
            <div class="flex flex-wrap items-end gap-3">
                <div class="min-w-56 flex-1">
                    <label for="invite-email" class="label">Почта</label>
                    <input
                        id="invite-email"
                        v-model="invite.email"
                        type="email"
                        autocomplete="off"
                        placeholder="name@company.ru"
                        :aria-invalid="Boolean(inviteError)"
                        :aria-describedby="inviteError ? 'invite-error' : 'invite-hint'"
                        class="input"
                        :class="inviteError ? 'border-red-500' : ''"
                    />
                </div>
                <div>
                    <label for="invite-role" class="label">Роль</label>
                    <select id="invite-role" v-model="invite.role" class="input w-auto">
                        <option v-for="role in ROLES" :key="role.code" :value="role.code">{{ role.label }}</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary py-2" :disabled="creating || !invite.email.trim()">{{ creating ? 'Создаём…' : 'Создать' }}</button>
            </div>
            <p v-if="inviteError" id="invite-error" role="alert" class="text-sm text-red-600">{{ inviteError }}</p>
            <p id="invite-hint" class="text-xs text-neutral-500">
                Пароль сгенерируется автоматически и появится на экране — передайте его человеку сами, письмо не отправляется.
                {{ ROLES.find((role) => role.code === invite.role).label }} {{ ROLES.find((role) => role.code === invite.role).hint }}.
            </p>
        </form>

        <p v-if="loading" class="mt-6 text-neutral-500" role="status">Загрузка…</p>

        <div v-else class="card mt-6 max-w-3xl overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="border-b border-neutral-200 text-left text-neutral-500">
                    <tr>
                        <th scope="col" class="px-5 py-3 font-medium">Участник</th>
                        <th scope="col" class="px-3 py-3 font-medium">Форм</th>
                        <th scope="col" class="px-3 py-3 font-medium">Роль</th>
                        <th scope="col" class="px-5 py-3"><span class="sr-only">Действия</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200">
                    <tr v-for="user in users" :key="user.id">
                        <th scope="row" class="px-5 py-3 text-left font-normal">
                            <span class="block font-medium text-neutral-900">{{ user.email }}<template v-if="isSelf(user)"> (вы)</template></span>
                            <span class="block text-xs text-neutral-500">{{ user.name }} · с {{ formatDate(user.createdAt) }}</span>
                        </th>
                        <td class="px-3 py-3 text-neutral-900 tabular-nums">{{ user.formsCount ?? 0 }}</td>
                        <td class="px-3 py-3">
                            <span v-if="isSelf(user)" class="text-neutral-700">Админ</span>
                            <select v-else :key="rolesVersion" :value="user.role" :aria-label="`Роль ${user.email}`" class="input w-auto py-1.5" @change="changeRole(user, $event.target.value)">
                                <option v-for="role in ROLES" :key="role.code" :value="role.code">{{ role.label }}</option>
                            </select>
                        </td>
                        <td class="px-5 py-3 text-right">
                            <button v-if="!isSelf(user)" type="button" class="btn" @click="resetPassword(user)">Сбросить пароль</button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
