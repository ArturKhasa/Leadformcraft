<script setup>
import { useRouter } from 'vue-router';
import { register } from '../auth';
import { useForm } from '../useForm';
import AuthCard from '../components/AuthCard.vue';
import FormField from '../components/FormField.vue';

const router = useRouter();

const { fields, errors, message, submitting, submit } = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
});

async function onSubmit() {
    if (await submit(register)) {
        router.replace({ name: 'home' });
    }
}
</script>

<template>
    <AuthCard title="Регистрация">
        <form novalidate @submit.prevent="onSubmit">
            <p v-if="message" role="alert" class="mb-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">
                {{ message }}
            </p>

            <FormField id="name" v-model="fields.name" label="Имя" autocomplete="name" :errors="errors.name" />
            <FormField id="email" v-model="fields.email" label="Email" type="email" autocomplete="email" :errors="errors.email" />
            <FormField
                id="password"
                v-model="fields.password"
                label="Пароль"
                type="password"
                autocomplete="new-password"
                :errors="errors.password"
            />
            <FormField
                id="password_confirmation"
                v-model="fields.password_confirmation"
                label="Повторите пароль"
                type="password"
                autocomplete="new-password"
                :errors="errors.password_confirmation"
            />

            <button
                type="submit"
                :disabled="submitting"
                class="mt-1 w-full rounded-md bg-neutral-900 px-4 py-2 font-medium text-white hover:bg-neutral-700 disabled:opacity-60"
            >
                {{ submitting ? 'Создаём аккаунт…' : 'Зарегистрироваться' }}
            </button>
        </form>

        <template #footer>
            Уже есть аккаунт?
            <RouterLink :to="{ name: 'login' }" class="font-medium text-neutral-900 underline">Войти</RouterLink>
        </template>
    </AuthCard>
</template>
