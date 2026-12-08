/**
 * Рекламные метки регистрации. Человек приходит с лендинга или из рекламы на /login или /register
 * с ?utm_source=…; до отправки формы он может перейти между страницами и обновить вкладку,
 * поэтому метки хранятся в localStorage и уходят на сервер вместе с регистрацией.
 */

const STORAGE_KEY = 'signup_utm';
// yclid — id клика в Яндекс Директе: по нему Метрика связывает регистрацию с рекламой
const KEYS = ['utm_source', 'utm_medium', 'utm_campaign', 'yclid'];

/** Запоминает метки из адреса. Новый набор меток заменяет прежний целиком; адрес без меток ничего не стирает. */
export function rememberUtm(query) {
    const utm = {};

    for (const key of KEYS) {
        const value = Array.isArray(query[key]) ? query[key][0] : query[key];

        if (typeof value === 'string' && value.trim()) {
            utm[key] = value.trim().slice(0, 255);
        }
    }

    if (!Object.keys(utm).length) {
        return;
    }

    try {
        localStorage.setItem(STORAGE_KEY, JSON.stringify(utm));
    } catch {
        // Хранилище недоступно (приватный режим, запрет в браузере) — регистрация пройдёт без меток.
    }
}

/** Запомненные метки; пустой объект, если их нет. */
export function storedUtm() {
    try {
        const saved = JSON.parse(localStorage.getItem(STORAGE_KEY) ?? '{}');
        const utm = {};

        for (const key of KEYS) {
            if (typeof saved?.[key] === 'string' && saved[key]) {
                utm[key] = saved[key];
            }
        }

        return utm;
    } catch {
        return {};
    }
}

export function forgetUtm() {
    try {
        localStorage.removeItem(STORAGE_KEY);
    } catch {
        // Нечего стирать.
    }
}

/**
 * ClientID посетителя в Яндекс Метрике. Счётчик стоит на лендинге и пишет его в куку _ym_uid
 * для всего домена, поэтому она видна и здесь, на поддомене приложения.
 */
export function metrikaClientId() {
    const match = document.cookie.match(/(?:^|;\s*)_ym_uid=(\d+)/);

    return match ? { ym_client_id: match[1] } : {};
}
