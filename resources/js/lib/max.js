/**
 * Запуск внутри мини-приложения MAX.
 *
 * MAX открывает страницу с данными запуска во фрагменте адреса:
 *   …/max/<bot>#WebAppData=<подписанные данные>&WebAppPlatform=…&WebAppVersion=…
 * Читаем их сразу при загрузке модуля, пока адрес никто не менял.
 */

const BRIDGE_URL = 'https://st.max.ru/js/max-web-app.js';
const UUID = /^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i;

const fragment = new URLSearchParams(location.hash.replace(/^#/, ''));
const fragmentInitData = fragment.get('WebAppData') || null;
const queryStartParam = new URLSearchParams(location.search).get('WebAppStartParam');

/** Подписанные данные запуска — сервер проверяет их токеном бота. Вне MAX — null. */
export function maxInitData() {
    return fragmentInitData ?? (window.WebApp?.initData || null);
}

/*
 * Параметр запуска (startapp). MAX пропускает в нём только латиницу, цифры, «_» и «-», до 512 символов,
 * а остальные параметры ссылки отбрасывает — поэтому id формы и UTM-метки упакованы в одну строку:
 *
 *   <id формы>__s-vk__m-cpc__c-winter_sale
 *
 * s, m, c, ct, t — utm_source, utm_medium, utm_campaign, utm_content, utm_term.
 * Значение с другими символами (кириллица, пробелы) кодируется base64url, ключ получает суффикс 64: c64-0LfQuNC80LA.
 */

export const MAX_START_PARAM_LIMIT = 512;

const UTM_KEYS = { s: 'source', m: 'medium', c: 'campaign', ct: 'content', t: 'term' };
const SEPARATOR = '__';
// Фигурные скобки оставляем как есть: это макросы рекламных кабинетов, они заменятся значением до перехода.
const PLAIN_VALUE = /^[A-Za-z0-9_{}-]+$/;

function toBase64Url(text) {
    const bytes = new TextEncoder().encode(text);

    return btoa(String.fromCharCode(...bytes)).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

function fromBase64Url(value) {
    const binary = atob(value.replace(/-/g, '+').replace(/_/g, '/'));

    return new TextDecoder().decode(Uint8Array.from(binary, (char) => char.charCodeAt(0)));
}

/** Собирает параметр запуска: id формы (можно без него — тогда откроется форма по умолчанию) и метки. */
export function buildMaxStartParam(formId, utm = {}) {
    const parts = formId ? [formId] : [];

    for (const [key, name] of Object.entries(UTM_KEYS)) {
        const value = String(utm[name] ?? '').trim();

        if (!value) {
            continue;
        }

        const plain = PLAIN_VALUE.test(value) && !value.includes(SEPARATOR) && !value.startsWith('_') && !value.endsWith('_');
        parts.push(plain ? `${key}-${value}` : `${key}64-${toBase64Url(value)}`);
    }

    return parts.join(SEPARATOR);
}

/** Разбирает параметр запуска. Непонятные части пропускаются, чтобы чужая или старая ссылка не ломала форму. */
export function parseMaxStartParam(value) {
    const result = { formId: null, utm: {} };

    for (const [index, part] of String(value ?? '').split(SEPARATOR).entries()) {
        if (index === 0 && UUID.test(part)) {
            result.formId = part.toLowerCase();
            continue;
        }

        const dash = part.indexOf('-');
        const key = dash === -1 ? '' : part.slice(0, dash);
        const encoded = key.endsWith('64');
        const name = UTM_KEYS[encoded ? key.slice(0, -2) : key];

        if (!name) {
            continue;
        }

        try {
            const text = encoded ? fromBase64Url(part.slice(dash + 1)) : part.slice(dash + 1);
            if (text) {
                result.utm[name] = text.slice(0, 255);
            }
        } catch {
            // Повреждённое значение метки не мешает открыть форму.
        }
    }

    return result;
}

function rawStartParam() {
    const fromInitData = new URLSearchParams(maxInitData() ?? '').get('start_param');

    return fromInitData || window.WebApp?.initDataUnsafe?.start_param || queryStartParam || '';
}

/** Id формы из ссылки max.ru/<bot>?startapp=<id>… или null, если открыта кнопка бота. */
export function maxStartFormId() {
    return parseMaxStartParam(rawStartParam()).formId;
}

/** UTM-метки, упакованные в ссылку на мини-приложение. */
export function maxStartUtm() {
    return parseMaxStartParam(rawStartParam()).utm;
}

let phoneRequested = false;

/**
 * Просит у MAX номер телефона: мессенджер показывает своё окно, и после согласия возвращает номер.
 * Спрашиваем один раз за открытие формы; при отказе или вне MAX возвращается null — человек вводит номер сам.
 */
export async function requestMaxPhone() {
    const request = window.WebApp?.requestContact;

    if (phoneRequested || typeof request !== 'function') {
        return null;
    }

    phoneRequested = true;

    try {
        const contact = await request.call(window.WebApp);
        const digits = String(contact?.phone ?? '').replace(/\D/g, '');

        // MAX отдаёт номер без «+», например 79991234567.
        return digits.length >= 10 && digits.length <= 15 ? `+${digits}` : null;
    } catch {
        return null;
    }
}

/** Подключает мост MAX; страница работает и без него, поэтому ошибки загрузки не мешают. */
export function loadMaxBridge() {
    if (document.getElementById('max-bridge')) {
        return;
    }

    const script = document.createElement('script');
    script.id = 'max-bridge';
    script.async = true;
    script.src = BRIDGE_URL;
    document.head.appendChild(script);
}
