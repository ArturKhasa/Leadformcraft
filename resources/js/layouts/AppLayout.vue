<script setup>
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { auth, logout } from '../auth';
import AppLogo from '../components/AppLogo.vue';

defineProps({
    wide: { type: Boolean, default: false },
});

const router = useRouter();
const leaving = ref(false);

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
                <div class="flex items-center gap-4 text-sm">
                    <span class="hidden text-neutral-600 sm:inline">{{ auth.user?.email }}</span>
                    <button type="button" :disabled="leaving" class="btn" @click="onLogout">Выйти</button>
                </div>
            </div>
        </header>

        <main class="mx-auto px-6 py-8" :class="wide ? 'max-w-7xl' : 'max-w-5xl'">
            <slot />
        </main>
    </div>
</template>
