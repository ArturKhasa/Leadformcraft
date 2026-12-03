const RULES = [
    [/^https:\/\/vk\.(ru|com)\/write-/i, 'Написать в сообщество'],
    [/^https:\/\/vk\.(ru|com)\/(club|public)/i, 'Перейти в сообщество'],
    [/^https:\/\/max\.ru\/join\//i, 'Открыть канал'],
    [/^https:\/\/max\.ru\/[^/?#]*_bot(\?start=.*)?$/i, 'Открыть чат-бота'],
    [/^https:\/\/t\.me\/\+/i, 'Открыть канал'],
    [/^https:\/\/t\.me\/[^/?#]*_?bot(\?start=.*)?$/i, 'Открыть чат-бота'],
    [/^https:\/\/ok\.ru\/group\//i, 'Перейти в группу'],
];

/** Подпись кнопки на экране «Спасибо» определяется по виду ссылки. */
export function successLinkLabel(url) {
    if (!isHttpUrl(url)) {
        return null;
    }

    return RULES.find(([pattern]) => pattern.test(url))?.[1] ?? 'Перейти на сайт';
}

export function isHttpUrl(url) {
    return typeof url === 'string' && /^https?:\/\//i.test(url);
}
