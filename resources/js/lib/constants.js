export const DEFAULT_GRADIENT = 'linear-gradient(rgb(82, 82, 82) 0%, rgb(23, 23, 23) 100%)';

export const THEMES = [
    { code: 'default', label: 'Нейтральная', gradient: DEFAULT_GRADIENT },
    { code: 'red', label: 'Красная', gradient: 'linear-gradient(rgb(255, 117, 131) 0%, rgb(230, 46, 64) 100%)' },
    { code: 'yellow', label: 'Жёлтая', gradient: 'linear-gradient(rgb(255, 213, 79) 0%, rgb(231, 169, 2) 100%)' },
    { code: 'green', label: 'Зелёная', gradient: 'linear-gradient(rgb(108, 217, 126) 0%, rgb(18, 179, 18) 100%)' },
    { code: 'turquoise', label: 'Бирюзовая', gradient: 'linear-gradient(rgb(138, 230, 230) 0%, rgb(18, 179, 179) 100%)' },
    { code: 'blue', label: 'Синяя', gradient: 'linear-gradient(rgb(115, 208, 255) 0%, rgb(56, 133, 225) 100%)' },
    { code: 'violet', label: 'Фиолетовая', gradient: 'linear-gradient(rgb(255, 77, 135) 0%, rgb(159, 64, 255) 100%)' },
    { code: 'pink', label: 'Розовая', gradient: 'linear-gradient(rgb(255, 128, 213) 0%, rgb(230, 69, 177) 100%)' },
];

export function themeGradient(code) {
    return THEMES.find((theme) => theme.code === code)?.gradient ?? DEFAULT_GRADIENT;
}

export const BUTTON_PRESETS = [
    'Отправить',
    'Участвовать',
    'Записаться',
    'Зарегистрироваться',
    'Заказать звонок',
    'Забронировать',
    'Получить консультацию',
    'Получить скидку',
    'Получить подарок',
    'Получить программу',
    'Рассчитать стоимость',
    'Связаться',
    'Получить предложение',
    'Принять участие',
    'Откликнуться',
    'Подать заявку',
];

export const BLOCK_GROUPS = [
    { code: 'contacts', label: 'Контакты' },
    { code: 'questions', label: 'Вопросы' },
    { code: 'content', label: 'Контент' },
];

export const BLOCK_CATALOG = [
    { type: 'InputFirstName', label: 'Имя', group: 'contacts', param: 'firstName', inputType: 'text', autocomplete: 'given-name' },
    { type: 'InputLastName', label: 'Фамилия', group: 'contacts', param: 'lastName', inputType: 'text', autocomplete: 'family-name' },
    { type: 'InputMiddleName', label: 'Отчество', group: 'contacts', param: 'middleName', inputType: 'text', autocomplete: 'additional-name' },
    { type: 'InputBirthday', label: 'День рождения', group: 'contacts', param: 'birthday', inputType: 'date', autocomplete: 'bday' },
    { type: 'InputPhone', label: 'Номер телефона', group: 'contacts', param: 'phone', inputType: 'tel', autocomplete: 'tel', placeholder: '+7 999 123-45-67' },
    { type: 'InputEmail', label: 'Почта', group: 'contacts', param: 'email', inputType: 'email', autocomplete: 'email', placeholder: 'name@mail.ru' },
    { type: 'InputCity', label: 'Город', group: 'contacts', param: 'city', inputType: 'text', autocomplete: 'address-level2' },
    { type: 'ListOptions', label: 'Варианты ответов', group: 'questions' },
    { type: 'Text', label: 'Текст', group: 'content' },
    { type: 'Images', label: 'Изображения', group: 'content' },
];

export function blockMeta(type) {
    return BLOCK_CATALOG.find((item) => item.type === type);
}

export function imageUrl(id) {
    return id ? `/api/images/${id}` : null;
}

export function newId() {
    return globalThis.crypto?.randomUUID?.() ?? `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 12)}`;
}
