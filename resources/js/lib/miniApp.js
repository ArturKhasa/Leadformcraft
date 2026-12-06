/**
 * Мини-приложение соцсети, в котором открыта публичная форма: MAX, Telegram, VK или Одноклассники.
 * Каждая соцсеть по-своему передаёт, кто открыл форму, какую форму открыть и с какими метками.
 */
import { loadMaxBridge, maxInitData, maxStartFormId, maxStartUtm, requestMaxPhone } from './max';
import { loadTelegramBridge, requestTelegramPhone, telegramInitData, telegramStartFormId, telegramStartUtm } from './telegram';
import { initVkBridge, requestVkEmail, requestVkPhone, vkLaunchParams, vkProfile, vkStartFormId, vkStartUtm } from './vk';

/**
 * @returns {null|{
 *   start: () => void,            подключает мост соцсети
 *   request: object,              параметры и заголовки, по которым сервер узнаёт посетителя
 *   formId: string|null,          форма из ссылки
 *   defaultFormUrl: string|null,  где узнать форму по умолчанию, если в ссылке её нет
 *   utm: object,                  метки из ссылки
 *   requestPhone: Function|null, requestEmail: Function|null, profile: Function|null
 * }} null — форма открыта как обычная страница
 */
export function miniApp(route) {
    if (route.name === 'max-app' || route.name === 'tg-app') {
        const isMax = route.name === 'max-app';
        const bot = route.params.bot;
        const initData = isMax ? maxInitData() : telegramInitData();
        const signed = isMax
            ? { params: { maxBot: bot }, headers: { 'X-Max-Init-Data': initData } }
            : { params: { tgBot: bot }, headers: { 'X-Telegram-Init-Data': initData } };

        return {
            start: isMax ? loadMaxBridge : loadTelegramBridge,
            request: initData ? signed : {},
            formId: isMax ? maxStartFormId() : telegramStartFormId(),
            defaultFormUrl: `/public/bots/${isMax ? 'max' : 'telegram'}/${encodeURIComponent(bot)}`,
            utm: isMax ? maxStartUtm() : telegramStartUtm(),
            requestPhone: initData ? (isMax ? requestMaxPhone : requestTelegramPhone) : null,
            requestEmail: null,
            profile: null,
        };
    }

    if (route.name === 'vk-app') {
        const launch = vkLaunchParams();

        return {
            start: initVkBridge,
            request: launch ? { headers: { 'X-Vk-Launch-Params': launch } } : {},
            formId: vkStartFormId(),
            defaultFormUrl: null,
            utm: vkStartUtm(),
            requestPhone: launch ? requestVkPhone : null,
            requestEmail: launch ? requestVkEmail : null,
            profile: launch ? vkProfile : null,
        };
    }

    return null;
}
