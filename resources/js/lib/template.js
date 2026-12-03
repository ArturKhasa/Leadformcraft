/**
 * Переменные в текстах формы. Поддерживается дата относительно момента открытия:
 *
 *   {{ now | date_modify: "+1 day" | date: "D MMMM YYYY" }}  ->  4 декабря 2026
 *
 * date_modify: «+N» или «-N» и единица: minute, hour, day, week, month, year.
 * date: D, DD, M, MM, MMM, MMMM, YY, YYYY, ddd, dddd, H, HH, mm.
 * Выражение, которое не удалось разобрать, остаётся в тексте как есть.
 */

const MONTHS = ['января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'];
const MONTHS_SHORT = ['янв.', 'февр.', 'мар.', 'апр.', 'мая', 'июн.', 'июл.', 'авг.', 'сент.', 'окт.', 'нояб.', 'дек.'];
const WEEKDAYS = ['воскресенье', 'понедельник', 'вторник', 'среда', 'четверг', 'пятница', 'суббота'];
const WEEKDAYS_SHORT = ['вс', 'пн', 'вт', 'ср', 'чт', 'пт', 'сб'];

export const DEFAULT_DATE_FORMAT = 'D MMMM YYYY';

// Кавычки могут быть «умными»: редакторы и телефоны заменяют прямые на парные.
const QUOTED = '["\'“”«»]([^"\'“”«»]*)["\'“”«»]';
const EXPRESSION = /\{\{\s*now\s*((?:\|[^|{}]*)*)\}\}/g;
const FILTER = new RegExp(`^\\s*([a-z_]+)\\s*(?::\\s*${QUOTED})?\\s*$`);
const SHIFT = /^\s*([+-])\s*(\d{1,4})\s*(minute|hour|day|week|month|year)s?\s*$/i;
const TOKEN = /YYYY|YY|MMMM|MMM|MM|M|DD|D|dddd|ddd|HH|H|mm/g;

const pad = (value) => String(value).padStart(2, '0');

function shift(date, expression) {
    const match = SHIFT.exec(expression);
    if (!match) {
        return null;
    }

    const amount = Number(match[2]) * (match[1] === '-' ? -1 : 1);
    const result = new Date(date);

    switch (match[3].toLowerCase()) {
        case 'minute':
            result.setMinutes(result.getMinutes() + amount);
            break;
        case 'hour':
            result.setHours(result.getHours() + amount);
            break;
        case 'day':
            result.setDate(result.getDate() + amount);
            break;
        case 'week':
            result.setDate(result.getDate() + amount * 7);
            break;
        case 'month':
            result.setMonth(result.getMonth() + amount);
            break;
        default:
            result.setFullYear(result.getFullYear() + amount);
    }

    return result;
}

export function formatDate(date, format = DEFAULT_DATE_FORMAT) {
    const tokens = {
        YYYY: date.getFullYear(),
        YY: pad(date.getFullYear() % 100),
        MMMM: MONTHS[date.getMonth()],
        MMM: MONTHS_SHORT[date.getMonth()],
        MM: pad(date.getMonth() + 1),
        M: date.getMonth() + 1,
        DD: pad(date.getDate()),
        D: date.getDate(),
        dddd: WEEKDAYS[date.getDay()],
        ddd: WEEKDAYS_SHORT[date.getDay()],
        HH: pad(date.getHours()),
        H: date.getHours(),
        mm: pad(date.getMinutes()),
    };

    return format.replace(TOKEN, (token) => tokens[token]);
}

function evaluate(filters, now) {
    let date = new Date(now);
    let format = DEFAULT_DATE_FORMAT;

    for (const source of filters.split('|').slice(1)) {
        const match = FILTER.exec(source);
        if (!match) {
            return null;
        }

        const [, name, argument] = match;

        if (name === 'date_modify' && argument !== undefined) {
            date = shift(date, argument);
            if (!date) {
                return null;
            }
        } else if (name === 'date') {
            format = argument || DEFAULT_DATE_FORMAT;
        } else {
            return null;
        }
    }

    return formatDate(date, format);
}

/** Подставляет значения переменных в строку. */
export function renderTemplate(text, now = new Date()) {
    if (typeof text !== 'string' || !text.includes('{{')) {
        return text;
    }

    return text.replace(EXPRESSION, (expression, filters) => evaluate(filters, now) ?? expression);
}

/** То же для документа форматированного текста: возвращает копию с подставленными значениями. */
export function renderTemplateDoc(node, now = new Date()) {
    if (!node || typeof node !== 'object') {
        return node;
    }

    if (node.type === 'text') {
        return { ...node, text: renderTemplate(node.text, now) };
    }

    return Array.isArray(node.content) ? { ...node, content: node.content.map((child) => renderTemplateDoc(child, now)) } : node;
}
