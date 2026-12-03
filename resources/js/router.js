import { createRouter, createWebHistory } from 'vue-router';
import { fetchUser } from './auth';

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
});

export default router;
