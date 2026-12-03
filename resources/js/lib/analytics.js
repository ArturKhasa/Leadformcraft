/**
 * Счётчики владельца формы: Яндекс Метрика и пиксель VK Рекламы.
 * Подключаются только на публичной странице формы, в предпросмотре редактора их нет.
 */

/** Имя цели, которое уходит в оба счётчика после отправки заявки. */
export const LEAD_GOAL = 'lead';

let metrikaId = null;
let vkPixelId = null;

function counterId(value) {
    const id = Number(value);
    return Number.isSafeInteger(id) && id > 0 ? id : null;
}

function loadScript(src, id) {
    if (document.getElementById(id)) {
        return;
    }

    const script = document.createElement('script');
    script.id = id;
    script.async = true;
    script.src = src;
    document.head.appendChild(script);
}

function initMetrika(id) {
    // Очередь вызовов до загрузки tag.js — как в стандартном коде счётчика.
    window.ym ??= function ym(...args) {
        (window.ym.a ??= []).push(args);
    };
    window.ym.l ??= Date.now();

    loadScript('https://mc.yandex.ru/metrika/tag.js', 'ym-tag');
    // Вебвизор не включаем: он записывает ввод в поля, а в форме персональные данные.
    window.ym(id, 'init', { clickmap: true, trackLinks: true, accurateTrackBounce: true });
}

function initVkPixel(id) {
    window._tmr ??= [];
    window._tmr.push({ id: String(id), type: 'pageView', start: Date.now() });
    loadScript('https://top-fwz1.mail.ru/js/code.js', 'tmr-code');
}

/** Запускает счётчики формы; открытие страницы засчитывается как просмотр. */
export function initAnalytics(form) {
    metrikaId = counterId(form.yandexMetrikaId);
    vkPixelId = counterId(form.vkPixelId);

    if (metrikaId) {
        initMetrika(metrikaId);
    }
    if (vkPixelId) {
        initVkPixel(vkPixelId);
    }
}

/** Сообщает счётчикам об отправленной заявке. */
export function trackLead() {
    if (metrikaId) {
        window.ym(metrikaId, 'reachGoal', LEAD_GOAL);
    }
    if (vkPixelId) {
        window._tmr.push({ id: String(vkPixelId), type: 'reachGoal', goal: LEAD_GOAL });
    }
}
