import { newId } from './constants';

const KEY = 'lf_visitor_id';
let memoryId = null;

/** Постоянный идентификатор посетителя; в iframe без доступа к хранилищу живёт до закрытия страницы. */
export function visitorId() {
    try {
        let id = localStorage.getItem(KEY);
        if (!id || !/^[A-Za-z0-9_-]{8,64}$/.test(id)) {
            id = newId();
            localStorage.setItem(KEY, id);
        }
        return id;
    } catch {
        memoryId ??= newId();
        return memoryId;
    }
}

/** Источник и UTM-метки из адреса страницы. */
export function visitMeta() {
    const params = new URLSearchParams(location.search);
    const param = (name) => params.get(name)?.slice(0, 255) || null;

    return {
        pageUrl: location.href.slice(0, 2048),
        referrer: document.referrer ? document.referrer.slice(0, 2048) : null,
        source: param('source'),
        locale: navigator.language ?? null,
        timezone: Intl.DateTimeFormat().resolvedOptions().timeZone ?? null,
        utm: {
            source: param('utm_source'),
            medium: param('utm_medium'),
            campaign: param('utm_campaign'),
            content: param('utm_content'),
            term: param('utm_term'),
        },
    };
}
