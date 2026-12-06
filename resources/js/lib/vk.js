/**
 * Запуск внутри мини-приложения VK. Одноклассники открывают то же приложение тем же способом.
 *
 * VK открывает страницу с подписанными параметрами запуска в строке запроса, а всё, что в ссылке
 * на приложение стоит после «#», передаёт во фрагменте адреса:
 *   vk.com/app123#<id формы>&utm_source=vk  →  …/vk?vk_app_id=123&vk_user_id=…&sign=…#<id формы>&utm_source=vk
 * Читаем их сразу при загрузке модуля, пока адрес никто не менял.
 */

const UUID = /^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i;
const UTM_NAMES = ['source', 'medium', 'campaign', 'content', 'term'];

const launchQuery = location.search.replace(/^\?/, '');
const launchHash = location.hash;

/** Подписанные параметры запуска — сервер проверяет их ключом приложения. Вне VK и OK — null. */
export function vkLaunchParams() {
    const params = new URLSearchParams(launchQuery);

    return params.has('sign') && params.has('vk_app_id') ? launchQuery : null;
}

/** Разбирает фрагмент ссылки: «#<id формы>&utm_source=…&ref=…». Непонятные части пропускаются. */
export function parseVkHash(hash) {
    let text = String(hash ?? '').replace(/^#\/?/, '');

    try {
        text = decodeURIComponent(text);
    } catch {
        // Фрагмент с одиночным «%»: разбираем как есть.
    }

    const [first = '', ...rest] = text.split('&');
    const params = new URLSearchParams(rest.join('&'));
    const utm = {};

    for (const name of UTM_NAMES) {
        const value = params.get(`utm_${name}`);

        if (value) {
            utm[name] = value.slice(0, 255);
        }
    }

    // Короткая метка ref — то же, что utm_content.
    if (!utm.content && params.get('ref')) {
        utm.content = params.get('ref').slice(0, 255);
    }

    return { formId: UUID.test(first) ? first.toLowerCase() : null, utm };
}

export function vkStartFormId() {
    return parseVkHash(launchHash).formId;
}

export function vkStartUtm() {
    return parseVkHash(launchHash).utm;
}

/** Собирает фрагмент ссылки на форму с метками. */
export function buildVkHash(formId, utm = {}) {
    const params = new URLSearchParams();

    for (const name of UTM_NAMES) {
        const value = String(utm[name] ?? '').trim();

        if (value) {
            params.set(`utm_${name}`, value);
        }
    }

    const query = params.toString();

    return query ? `${formId}&${query}` : formId;
}

/*
 * Мост VK Bridge: приложение обращается к клиенту VK сообщениями. Android и iOS дают для этого свои объекты,
 * в браузере страница открыта во фрейме и пишет родительскому окну. Ответ приходит событием с тем же request_id.
 */

const pending = new Map();
let sequence = 0;
let listening = false;

function onBridgeEvent(event) {
    const requestId = event?.data?.request_id;
    const request = pending.get(requestId);

    if (!request || typeof event.type !== 'string') {
        return;
    }

    pending.delete(requestId);
    event.type.endsWith('Failed') ? request.reject(event.data) : request.resolve(event.data);
}

function listen() {
    if (listening) {
        return;
    }

    listening = true;
    window.addEventListener('VKWebAppEvent', (event) => onBridgeEvent(event.detail));
    window.addEventListener('message', (event) => onBridgeEvent(event.data));
}

/** Вызывает метод VK Bridge. timeout — сколько миллисекунд ждать ответ; 0 — пока человек не ответит в окне VK. */
export function vkSend(method, params = {}, timeout = 0) {
    listen();

    return new Promise((resolve, reject) => {
        const requestId = ++sequence;
        const payload = { ...params, request_id: requestId };
        const android = window.AndroidBridge;
        const ios = window.webkit?.messageHandlers;

        pending.set(requestId, { resolve, reject });

        try {
            if (android && typeof android[method] === 'function') {
                android[method](JSON.stringify(payload));
            } else if (ios?.[method]?.postMessage) {
                ios[method].postMessage(payload);
            } else if (window.parent !== window) {
                window.parent.postMessage({ handler: method, params: payload, type: 'vk-connect', connectVersion: '2.15.0' }, '*');
            } else {
                throw new Error('VK Bridge недоступен');
            }
        } catch (error) {
            pending.delete(requestId);
            reject(error);

            return;
        }

        if (timeout) {
            setTimeout(() => {
                if (pending.delete(requestId)) {
                    reject(new Error('VK Bridge не ответил'));
                }
            }, timeout);
        }
    });
}

/** Сообщает клиенту VK, что приложение загрузилось: без этого он держит экран загрузки. */
export function initVkBridge() {
    vkSend('VKWebAppInit', {}, 10000).catch(() => {});
}

/** Имя и фамилия из профиля: клиент отдаёт их без запроса разрешения. */
export async function vkProfile() {
    try {
        const user = await vkSend('VKWebAppGetUserInfo', {}, 5000);

        return { firstName: user?.first_name || null, lastName: user?.last_name || null };
    } catch {
        return null;
    }
}

/** Просит номер телефона: клиент показывает своё окно. При отказе возвращается null — человек вводит номер сам. */
export async function requestVkPhone() {
    try {
        const digits = String((await vkSend('VKWebAppGetPhoneNumber'))?.phone_number ?? '').replace(/\D/g, '');

        return digits.length >= 10 && digits.length <= 15 ? `+${digits}` : null;
    } catch {
        return null;
    }
}

/** Просит почту: клиент показывает своё окно. При отказе возвращается null. */
export async function requestVkEmail() {
    try {
        return String((await vkSend('VKWebAppGetEmail'))?.email ?? '').trim() || null;
    } catch {
        return null;
    }
}
