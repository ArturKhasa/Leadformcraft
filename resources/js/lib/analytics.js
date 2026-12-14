/**
 * Счётчики владельца формы: Яндекс Метрика, пиксель VK Рекламы и пиксель Авито.
 * Подключаются только на публичной странице формы, в предпросмотре редактора их нет.
 */

/** Имя цели, которое уходит в Метрику и VK после отправки заявки. */
export const LEAD_GOAL = 'lead';

/** Цели пикселя Авито: кроме заявки он получает шаги заполнения формы, каждый один раз за визит. */
export const AVITO_GOALS = {
    option: 'option_selected',
    name: 'name_input',
    phone: 'phone_input',
    consent: 'consent_checked',
    lead: 'lead_success',
};

let metrikaId = null;
let vkPixelId = null;
let avitoPixelId = null;
const avitoSent = new Set();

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

function initAvitoPixel(id) {
    // Очередь событий до загрузки tag.js — как в стандартном коде пикселя.
    const queue = (window._apxl ??= []);
    queue.push({ id, start: Date.now() });
    queue.q ??= [];
    queue.sendEvent ??= (args) => queue.q.push([args, location.href, Date.now()]);
    loadScript('https://ac.avito.ru/tag.js', 'apxl-code');
}

function sendAvitoGoal(goalName) {
    if (!avitoPixelId || avitoSent.has(goalName)) {
        return;
    }

    avitoSent.add(goalName);
    window._apxl.sendEvent({ type: 'reachGoal', id: avitoPixelId, goalName });
}

/** Запускает счётчики формы; открытие страницы засчитывается как просмотр. */
export function initAnalytics(form) {
    metrikaId = counterId(form.yandexMetrikaId);
    vkPixelId = counterId(form.vkPixelId);
    avitoPixelId = counterId(form.avitoPixelId);

    if (metrikaId) {
        initMetrika(metrikaId);
    }
    if (vkPixelId) {
        initVkPixel(vkPixelId);
    }
    if (avitoPixelId) {
        initAvitoPixel(avitoPixelId);
    }
}

/**
 * Сообщает пикселю Авито, до какого шага дошёл посетитель: выбрал ответ, ввёл имя или телефон, дал согласие.
 * Вызывается после действий самого посетителя, поэтому подставленные заранее значения шагом не считаются.
 */
export function trackProgress(form, values, privacy) {
    if (!avitoPixelId) {
        return;
    }

    for (const block of form.blocks ?? []) {
        const value = values[block.id];

        if (block.type === 'ListOptions' && value?.options?.length) {
            sendAvitoGoal(AVITO_GOALS.option);
        } else if (block.type === 'InputFirstName' && String(value ?? '').trim().length > 1) {
            sendAvitoGoal(AVITO_GOALS.name);
        } else if (block.type === 'InputPhone' && String(value ?? '').replace(/\D/g, '').length > 4) {
            sendAvitoGoal(AVITO_GOALS.phone);
        }
    }

    if (privacy) {
        sendAvitoGoal(AVITO_GOALS.consent);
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
    sendAvitoGoal(AVITO_GOALS.lead);
}
