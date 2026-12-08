<script setup>
import { useRouter } from 'vue-router';
import { auth, createWorkspace, logout } from '../auth';
import { useForm } from '../useForm';
import AuthCard from '../components/AuthCard.vue';
import FormField from '../components/FormField.vue';

const router = useRouter();

// Экран один на два случая: первое пространство после регистрации и ещё одно для действующего пользователя.
const isAdditional = Boolean(auth.user?.workspace);

const { fields, errors, message, submitting, submit } = useForm({ name: '' });

async function onSubmit() {
    if (await submit(({ name }) => createWorkspace(name.trim()))) {
        // Дополнительное пространство начинается с выбора тарифа: без него формы не создать.
        router.replace({ name: isAdditional ? 'tariff' : 'home' });
    }
}

async function onLogout() {
    await logout();
    router.replace({ name: 'login' });
}
</script>

<template>
    <AuthCard :title="isAdditional ? 'Новое пространство' : 'Как называется ваша компания?'">
        <p v-if="isAdditional" class="-mt-4 mb-6 text-neutral-600">
            У пространства свои формы, чат-боты, команда и тариф. Бесплатный тариф действует только в первом пространстве — в новом формы
            заработают после оплаты тарифа.
        </p>
        <p v-else class="-mt-4 mb-6 text-neutral-600">
            Это название пространства: в нём будут ваши формы и чат-боты. Позже вы сможете добавить в него коллег.
        </p>

        <form novalidate @submit.prevent="onSubmit">
            <p v-if="message" role="alert" class="mb-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">{{ message }}</p>

            <FormField id="name" v-model="fields.name" label="Название пространства" autocomplete="organization" :errors="errors.name" />

            <button type="submit" :disabled="submitting || !fields.name.trim()" class="btn btn-primary mt-1 w-full py-2.5 text-base">
                {{ submitting ? 'Создаём…' : 'Создать пространство' }}
            </button>
        </form>

        <template #footer>
            <template v-if="isAdditional">
                <RouterLink :to="{ name: 'home' }" class="font-semibold text-brand-700 underline">Вернуться в «{{ auth.user.workspace.name }}»</RouterLink>
            </template>
            <template v-else>
                Вы вошли как {{ auth.user?.email }}.
                <button type="button" class="font-semibold text-brand-700 underline" @click="onLogout">Выйти</button>
            </template>
        </template>
    </AuthCard>
</template>
