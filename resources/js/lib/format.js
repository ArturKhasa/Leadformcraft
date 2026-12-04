const dateTime = new Intl.DateTimeFormat('ru', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
const dateOnly = new Intl.DateTimeFormat('ru', { day: '2-digit', month: 'long', year: 'numeric' });

export function formatDateTime(value) {
    return value ? dateTime.format(new Date(value)) : '—';
}

export function formatDate(value) {
    return value ? dateOnly.format(new Date(value)) : '—';
}

/** Текст первой ошибки из ответа Laravel. */
export function errorMessage(error, fallback = 'Не удалось выполнить запрос. Попробуйте ещё раз.') {
    const data = error?.response?.data;
    const first = data?.errors ? Object.values(data.errors)[0]?.[0] : null;

    return first ?? data?.message ?? fallback;
}

const rubles = new Intl.NumberFormat('ru');

export function formatMoney(value) {
    return `${rubles.format(value)} ₽`;
}

/** «1 заявка», «3 заявки», «10 заявок». */
export function plural(count, one, few, many) {
    const mod10 = count % 10;
    const mod100 = count % 100;
    const word = mod10 === 1 && mod100 !== 11 ? one : mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14) ? few : many;

    return `${count} ${word}`;
}
