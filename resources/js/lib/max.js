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

/** Id формы из ссылки max.ru/<bot>?startapp=<id> или null, если открыта кнопка бота. */
export function maxStartFormId() {
    const fromInitData = new URLSearchParams(maxInitData() ?? '').get('start_param');
    const value = fromInitData || window.WebApp?.initDataUnsafe?.start_param || queryStartParam || '';

    return UUID.test(value) ? value.toLowerCase() : null;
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
