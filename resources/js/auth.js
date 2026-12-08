import { computed, reactive, readonly } from 'vue';
import api from './api';
import { forgetUtm, metrikaClientId, storedUtm } from './lib/utm';

const state = reactive({
    user: null,
    loaded: false,
});

let pending = null;

/**
 * Запросы несут id пространства, в котором открыта страница: если в другой вкладке его сменили,
 * сервер ответит 409 workspace_changed вместо записи не туда.
 */
function setUser(user) {
    state.user = user;

    if (user?.workspace) {
        api.defaults.headers.common['X-Workspace'] = user.workspace.id;
    } else {
        delete api.defaults.headers.common['X-Workspace'];
    }
}

api.interceptors.response.use(undefined, (error) => {
    if (error.response?.status === 409 && error.response.data?.code === 'workspace_changed') {
        location.reload();
    }

    return Promise.reject(error);
});

/** Загружает текущего пользователя один раз за жизнь страницы. */
export function fetchUser() {
    if (state.loaded) {
        return Promise.resolve(state.user);
    }

    pending ??= api
        .get('/user')
        .then(({ data }) => {
            setUser(data.user);
        })
        .catch((error) => {
            if (error.response?.status !== 401) {
                throw error;
            }
            setUser(null);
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
    setUser(data.user);
    state.loaded = true;
}

export async function register(payload) {
    // Метки рекламы, с которыми человек пришёл на вход или регистрацию, сохраняются в его аккаунте.
    const { data } = await api.post('/register', { ...payload, ...storedUtm(), ...metrikaClientId() });
    forgetUtm();
    setUser(data.user);
    state.loaded = true;
}

export async function logout() {
    await api.post('/logout');
    setUser(null);
    state.loaded = true;
}

/** Новое пространство: пользователь становится его админом и сразу переходит в него. */
export async function createWorkspace(name) {
    const { data } = await api.post('/workspace', { name });
    setUser(data.data);
}

/** Переход в другое своё пространство. Страницу после этого нужно загрузить заново. */
export async function switchWorkspace(id) {
    const { data } = await api.post(`/workspaces/${id}/switch`);
    setUser(data.data);
}

export const auth = readonly(state);

/** Админ управляет командой и ботами и видит формы всех участников пространства. */
export const isAdmin = computed(() => state.user?.role === 'admin');
