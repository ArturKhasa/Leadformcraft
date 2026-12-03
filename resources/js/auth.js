import { computed, reactive, readonly } from 'vue';
import api from './api';

const state = reactive({
    user: null,
    loaded: false,
});

let pending = null;

/** Загружает текущего пользователя один раз за жизнь страницы. */
export function fetchUser() {
    if (state.loaded) {
        return Promise.resolve(state.user);
    }

    pending ??= api
        .get('/user')
        .then(({ data }) => {
            state.user = data.user;
        })
        .catch((error) => {
            if (error.response?.status !== 401) {
                throw error;
            }
            state.user = null;
        })
        .then(() => {
            state.loaded = true;
            return state.user;
        })
        .finally(() => {
            pending = null;
        });

    return pending;
}

export async function login(credentials) {
    const { data } = await api.post('/login', credentials);
    state.user = data.user;
    state.loaded = true;
}

export async function register(payload) {
    const { data } = await api.post('/register', payload);
    state.user = data.user;
    state.loaded = true;
}

export async function logout() {
    await api.post('/logout');
    state.user = null;
    state.loaded = true;
}

/** Название пространства после регистрации: пользователь становится его админом. */
export async function createWorkspace(name) {
    const { data } = await api.post('/workspace', { name });
    state.user = data.data;
}

export const auth = readonly(state);

/** Админ управляет командой и ботами и видит формы всех участников пространства. */
export const isAdmin = computed(() => state.user?.role === 'admin');
