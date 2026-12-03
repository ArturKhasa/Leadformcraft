<script setup>
import { useRoute, useRouter } from 'vue-router';
import { login } from '../auth';
import { useForm } from '../useForm';
import AuthCard from '../components/AuthCard.vue';
import FormField from '../components/FormField.vue';

const route = useRoute();
const router = useRouter();

const { fields, errors, message, submitting, submit } = useForm({
    email: '',
    password: '',
    remember: false,
});

async function onSubmit() {
    if (await submit(login)) {
        const redirect = route.query.redirect;
        // Только внутренние пути, чтобы не увести на чужой сайт.
        const target = typeof redirect === 'string' && redirect.startsWith('/') && !redirect.startsWith('//')
            ? redirect
            : { name: 'home' };
        router.replace(target);
    }
}
</script>

<template>
    <AuthCard title="Вход">
        <form novalidate @submit.prevent="onSubmit">
            <p v-if="message" role="alert" class="mb-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">
                {{ message }}
            </p>

            <FormField id="email" v-model="fields.email" label="Email" type="email" autocomplete="email" :errors="errors.email" />
            <FormField
                id="password"
                v-model="fields.password"
                label="Пароль"
                type="password"
                autocomplete="current-password"
                :errors="errors.password"
            />

            <label class="mb-5 flex items-center gap-2 text-sm text-neutral-700">
                <input v-model="fields.remember" type="checkbox" class="size-4 rounded border-neutral-300" />
                Запомнить меня
            </label>

            <button
                type="submit"
                :disabled="submitting"
                class="w-full rounded-md bg-neutral-900 px-4 py-2 font-medium text-white hover:bg-neutral-700 disabled:opacity-60"
            >
                {{ submitting ? 'Входим…' : 'Войти' }}
            </button>
        </form>

        <template #footer>
            Нет аккаунта?
            <RouterLink :to="{ name: 'register' }" class="font-medium text-neutral-900 underline">Зарегистрироваться</RouterLink>
        </template>
    </AuthCard>
</template>
