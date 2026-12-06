<script setup>
import { useRouter } from 'vue-router';
import { computed, ref } from 'vue';
import { auth, isAdmin, logout } from '../auth';
import AppLogo from '../components/AppLogo.vue';

defineProps({
    wide: { type: Boolean, default: false },
});

const router = useRouter();
const leaving = ref(false);

const sections = computed(() => [
    { to: { name: 'home' }, label: 'Формы' },
    { to: { name: 'max-bots' }, label: 'Чат-боты' },
    ...(isAdmin.value
        ? [
              { to: { name: 'integrations' }, label: 'Интеграции' },
              { to: { name: 'team' }, label: 'Команда' },
          ]
        : []),
    { to: { name: 'tariff' }, label: 'Тариф' },
]);

async function onLogout() {
    leaving.value = true;
    try {
        await logout();
        router.replace({ name: 'login' });
    } finally {
        leaving.value = false;
    }
}
</script>

<template>
    <div class="min-h-screen bg-neutral-50">
        <header class="border-b border-neutral-200 bg-white">
            <div class="mx-auto flex items-center justify-between gap-4 px-6 py-3.5" :class="wide ? 'max-w-7xl' : 'max-w-5xl'">
                <RouterLink :to="{ name: 'home' }" class="rounded-sm text-xl" aria-label="LeadFormCraft — к списку форм"><AppLogo /></RouterLink>
                <nav class="mr-auto ml-4 flex gap-1 text-sm font-medium" aria-label="Разделы">
                    <RouterLink
                        v-for="item in sections"
                        :key="item.label"
                        :to="item.to"
                        class="whitespace-nowrap rounded-md px-3 py-1.5 text-neutral-600 hover:bg-neutral-100 hover:text-neutral-900"
                        exact-active-class="bg-brand-50 text-brand-700 hover:bg-brand-50 hover:text-brand-700"
                    >
                        {{ item.label }}
                    </RouterLink>
                </nav>
                <div class="flex items-center gap-4 text-sm">
                    <span class="hidden text-right leading-tight md:block">
                        <span class="block font-medium text-neutral-900">{{ auth.user?.workspace?.name }}</span>
                        <span class="block text-xs text-neutral-500">{{ auth.user?.email }}</span>
                    </span>
                    <button type="button" :disabled="leaving" class="btn" @click="onLogout">Выйти</button>
                </div>
            </div>
        </header>

        <main class="mx-auto px-6 py-8" :class="wide ? 'max-w-7xl' : 'max-w-5xl'">
            <slot />
        </main>
    </div>
</template>
