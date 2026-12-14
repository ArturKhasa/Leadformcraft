import api from '../api';

/**
 * Сообщает серверу о шаге пользователя: share_opened, link_copied, tariff_opened.
 * Статистика не должна мешать работе, поэтому ошибки не показываются.
 */
export function trackStep(name, formId = null) {
    api.post('/events', { name, formId }).catch(() => {});
}
