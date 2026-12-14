<script setup>
import { useRouter } from 'vue-router';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { auth, isAdmin, logout, switchWorkspace } from '../auth';
import { errorMessage } from '../lib/format';
import AppLogo from '../components/AppLogo.vue';
import SupportDialog from '../components/SupportDialog.vue';

defineProps({
    wide: { type: Boolean, default: false },
});

const router = useRouter();
const leaving = ref(false);

// Меню аккаунта: настройки пространства, переход между своими пространствами и выход.
const menu = ref(null);
const menuOpen = ref(false);
const switching = ref(false);

function closeOnOutside(event) {
    if (menuOpen.value && !menu.value?.contains(event.target)) {
        menuOpen.value = false;
    }
}

function closeOnEscape(event) {
    if (event.key === 'Escape' && menuOpen.value) {
        menuOpen.value = false;
        menu.value?.querySelector('button')?.focus();
    }
}

onMounted(() => {
    document.addEventListener('click', closeOnOutside);
    document.addEventListener('keydown', closeOnEscape);
});

onBeforeUnmount(() => {
    document.removeEventListener('click', closeOnOutside);
    document.removeEventListener('keydown', closeOnEscape);
});

async function onSwitch(workspace) {
    if (switching.value || workspace.id === auth.user.workspace.id) {
        menuOpen.value = false;
        return;
    }

    switching.value = true;

    try {
        await switchWorkspace(workspace.id);
        // Все разделы показывают данные пространства — загружаем приложение заново с его списка форм.
        location.assign('/');
    } catch (error) {
        switching.value = false;
        alert(errorMessage(error, 'Не удалось перейти в пространство.'));
    }
}

// В шапке остаются рабочие разделы, настройки пространства уходят в меню аккаунта.
const sections = [
    { to: { name: 'home' }, label: 'Формы' },
    { to: { name: 'max-bots' }, label: 'Чат-боты' },
];

const settings = computed(() => [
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
            <!-- На телефоне шапка в два ряда: логотип и меню аккаунта, под ними разделы -->
            <div class="mx-auto flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3.5 sm:flex-nowrap sm:px-6" :class="wide ? 'max-w-7xl' : 'max-w-5xl'">
                <RouterLink :to="{ name: 'home' }" class="shrink-0 rounded-sm text-lg sm:text-xl" aria-label="LeadFormCraft — к списку форм"><AppLogo /></RouterLink>
                <nav class="order-last -mx-1 flex w-full gap-1 text-sm font-medium sm:order-none sm:mx-0 sm:mr-auto sm:ml-4 sm:w-auto" aria-label="Разделы">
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
                <div class="flex min-w-0 items-center gap-2 text-sm sm:gap-3">
                    <SupportDialog />
                    <div ref="menu" class="relative">
                        <button
                            type="button"
                            class="flex items-center gap-2 rounded-md px-2 py-1 text-right leading-tight hover:bg-neutral-100"
                            aria-haspopup="true"
                            :aria-expanded="menuOpen"
                            aria-controls="account-menu"
                            @click="menuOpen = !menuOpen"
                        >
                            <span>
                                <span class="block max-w-24 truncate font-medium text-neutral-900 sm:max-w-56">{{ auth.user?.workspace?.name }}</span>
                                <span class="hidden text-xs text-neutral-500 md:block">{{ auth.user?.email }}</span>
                            </span>
                            <svg viewBox="0 0 20 20" class="size-4 shrink-0 text-neutral-500" fill="currentColor" aria-hidden="true">
                                <path d="M5.3 7.3a1 1 0 0 1 1.4 0L10 10.6l3.3-3.3a1 1 0 1 1 1.4 1.4l-4 4a1 1 0 0 1-1.4 0l-4-4a1 1 0 0 1 0-1.4Z" />
                            </svg>
                            <span class="sr-only">Меню аккаунта</span>
                        </button>

                        <div
                            v-show="menuOpen"
                            id="account-menu"
                            class="absolute right-0 z-30 mt-2 w-72 max-w-[calc(100vw-2rem)] rounded-lg border border-neutral-200 bg-white py-2 text-left shadow-lg"
                        >
                            <nav class="mb-2 border-b border-neutral-200 pb-2 font-medium" aria-label="Настройки пространства">
                                <RouterLink
                                    v-for="item in settings"
                                    :key="item.label"
                                    :to="item.to"
                                    class="block px-4 py-2 text-neutral-700 hover:bg-neutral-100 hover:text-neutral-900"
                                    exact-active-class="bg-brand-50 text-brand-700 hover:bg-brand-50 hover:text-brand-700"
                                    @click="menuOpen = false"
                                >
                                    {{ item.label }}
                                </RouterLink>
                            </nav>
                            <p class="px-4 pb-1 text-xs text-neutral-500">Ваши пространства</p>
                            <ul>
                                <li v-for="workspace in auth.user?.workspaces ?? []" :key="workspace.id">
                                    <button
                                        type="button"
                                        class="flex w-full items-center gap-3 px-4 py-2 text-left hover:bg-neutral-100 disabled:opacity-60"
                                        :aria-current="workspace.id === auth.user.workspace.id ? 'true' : undefined"
                                        :disabled="switching"
                                        @click="onSwitch(workspace)"
                                    >
                                        <span class="min-w-0 flex-1">
                                            <span class="block truncate font-medium text-neutral-900">{{ workspace.name }}</span>
                                            <span class="block text-xs text-neutral-500">{{ workspace.role === 'admin' ? 'Админ' : 'Пользователь' }}</span>
                                        </span>
                                        <svg
                                            v-if="workspace.id === auth.user.workspace.id"
                                            viewBox="0 0 20 20"
                                            class="size-5 shrink-0 text-brand-600"
                                            fill="currentColor"
                                            aria-hidden="true"
                                        >
                                            <path d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0L3.3 9.7a1 1 0 1 1 1.4-1.4l3.8 3.8 6.8-6.8a1 1 0 0 1 1.4 0Z" />
                                        </svg>
                                    </button>
                                </li>
                            </ul>
                            <RouterLink
                                :to="{ name: 'workspace-setup' }"
                                class="block px-4 py-2 font-medium text-brand-700 hover:bg-neutral-100 hover:text-brand-800"
                                @click="menuOpen = false"
                            >
                                Создать пространство
                            </RouterLink>
                            <div class="mt-2 border-t border-neutral-200 pt-2">
                                <button
                                    type="button"
                                    :disabled="leaving"
                                    class="block w-full px-4 py-2 text-left font-medium text-neutral-700 hover:bg-neutral-100 hover:text-neutral-900 disabled:opacity-60"
                                    @click="onLogout"
                                >
                                    Выйти
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <main class="mx-auto px-4 py-6 sm:px-6 sm:py-8" :class="wide ? 'max-w-7xl' : 'max-w-5xl'">
            <slot />
        </main>
    </div>
</template>
