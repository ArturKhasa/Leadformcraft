import { createRouter, createWebHistory } from 'vue-router';
import { fetchUser } from './auth';
import { rememberUtm } from './lib/utm';

const router = createRouter({
    history: createWebHistory(),
    routes: [
        {
            path: '/',
            name: 'home',
            component: () => import('./pages/Forms.vue'),
            meta: { requiresAuth: true },
        },
        {
            path: '/forms/:id',
            name: 'form',
            component: () => import('./pages/FormEditor.vue'),
            meta: { requiresAuth: true },
        },
        {
            path: '/f/:id',
            name: 'public-form',
            component: () => import('./pages/PublicForm.vue'),
            meta: { public: true },
        },
        {
            // Мини-приложение MAX: адрес, который владелец вписывает в настройки своего бота
            path: '/max/:bot',
            name: 'max-app',
            component: () => import('./pages/PublicForm.vue'),
            meta: { public: true },
        },
        {
            // Мини-приложение Telegram: адрес для настроек бота в BotFather
            path: '/tg/:bot',
            name: 'tg-app',
            component: () => import('./pages/PublicForm.vue'),
            meta: { public: true },
        },
        {
            // Мини-приложение VK сервиса (оно же в Одноклассниках): форма приходит во фрагменте адреса
            path: '/vk',
            name: 'vk-app',
            component: () => import('./pages/PublicForm.vue'),
            meta: { public: true },
        },
        {
            // Назвать пространство: первое — сразу после регистрации, следующие — из меню пространств
            path: '/workspace/new',
            name: 'workspace-setup',
            component: () => import('./pages/WorkspaceSetup.vue'),
            meta: { requiresAuth: true, setup: true },
        },
        {
            path: '/team',
            name: 'team',
            component: () => import('./pages/Team.vue'),
            meta: { requiresAuth: true, adminOnly: true },
        },
        {
            path: '/integrations',
            name: 'integrations',
            component: () => import('./pages/Integrations.vue'),
            meta: { requiresAuth: true, adminOnly: true },
        },
        {
            // Лимиты видят все участники, оплатой распоряжается админ
            path: '/tariff',
            name: 'tariff',
            component: () => import('./pages/Tariff.vue'),
            meta: { requiresAuth: true },
        },
        {
            path: '/max-bots',
            name: 'max-bots',
            component: () => import('./pages/MaxBots.vue'),
            meta: { requiresAuth: true },
        },
        {
            path: '/login',
            name: 'login',
            component: () => import('./pages/Login.vue'),
            meta: { guestOnly: true },
        },
        {
            path: '/register',
            name: 'register',
            component: () => import('./pages/Register.vue'),
            meta: { guestOnly: true },
        },
        { path: '/:pathMatch(.*)*', redirect: { name: 'home' } },
    ],
});

router.beforeEach(async (to) => {
    // Метки из рекламы и с лендинга запоминаем до регистрации.
    if (to.name === 'login' || to.name === 'register') {
        rememberUtm(to.query);
    }

    // Публичная форма открывается посетителями без аккаунта — сессию не запрашиваем.
    if (to.meta.public) {
        return;
    }

    const user = await fetchUser();

    if (to.meta.requiresAuth && !user) {
        return { name: 'login', query: to.fullPath !== '/' ? { redirect: to.fullPath } : {} };
    }

    if (to.meta.guestOnly && user) {
        return { name: 'home' };
    }

    if (user && to.meta.requiresAuth) {
        // Без пространства доступен только экран его создания.
        if (!user.workspace && !to.meta.setup) {
            return { name: 'workspace-setup' };
        }
        if (to.meta.adminOnly && user.role !== 'admin') {
            return { name: 'home' };
        }
    }
});

export default router;
