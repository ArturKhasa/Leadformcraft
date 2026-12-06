/**
 * Запуск внутри мини-приложения Telegram.
 *
 * Telegram открывает страницу с данными запуска во фрагменте адреса:
 *   …/tg/<bot>#tgWebAppData=<подписанные данные>&tgWebAppVersion=…&tgWebAppPlatform=…
 * Читаем их сразу при загрузке модуля, пока адрес никто не менял.
 * Параметр запуска (startapp) устроен так же, как в MAX, поэтому разбирается тем же кодом.
 */
import { parseMaxStartParam } from './max';

const BRIDGE_URL = 'https://telegram.org/js/telegram-web-app.js';

const fragment = new URLSearchParams(location.hash.replace(/^#/, ''));
const fragmentInitData = fragment.get('tgWebAppData') || null;
const queryStartParam = new URLSearchParams(location.search).get('tgWebAppStartParam');

/** Подписанные данные запуска — сервер проверяет их токеном бота. Вне Telegram — null. */
export function telegramInitData() {
    return fragmentInitData ?? (window.Telegram?.WebApp?.initData || null);
}

function startParam() {
    const fromInitData = new URLSearchParams(telegramInitData() ?? '').get('start_param');

    return parseMaxStartParam(fromInitData || window.Telegram?.WebApp?.initDataUnsafe?.start_param || queryStartParam || '');
}

/** Id формы из ссылки t.me/<bot>?startapp=<id>… или null, если открыта кнопка бота. */
export function telegramStartFormId() {
    return startParam().formId;
}

/** UTM-метки, упакованные в ссылку на мини-приложение. */
export function telegramStartUtm() {
    return startParam().utm;
}

/**
 * Просит у Telegram номер телефона: мессенджер показывает своё окно и после согласия возвращает номер.
 * При отказе, в старом клиенте или вне Telegram возвращается null — человек вводит номер сам.
 */
export function requestTelegramPhone() {
    const app = window.Telegram?.WebApp;

    if (typeof app?.requestContact !== 'function') {
        return Promise.resolve(null);
    }

    return new Promise((resolve) => {
        try {
            app.requestContact((shared, response) => {
                const digits = String(response?.responseUnsafe?.contact?.phone_number ?? '').replace(/\D/g, '');

                resolve(shared && digits.length >= 10 && digits.length <= 15 ? `+${digits}` : null);
            });
        } catch {
            resolve(null);
        }
    });
}

/** Подключает мост Telegram; страница работает и без него, поэтому ошибки загрузки не мешают. */
export function loadTelegramBridge() {
    if (document.getElementById('telegram-bridge')) {
        return;
    }

    const script = document.createElement('script');
    script.id = 'telegram-bridge';
    script.async = true;
    script.src = BRIDGE_URL;
    script.onload = () => {
        const app = window.Telegram?.WebApp;

        try {
            app?.ready();
            app?.expand();
            // Защита от случайного закрытия: мессенджер переспросит, если форму смахнули, не отправив.
            app?.enableClosingConfirmation?.();
        } catch {
            // Старый клиент без этих методов: форма всё равно работает.
        }
    };
    document.head.appendChild(script);
}
