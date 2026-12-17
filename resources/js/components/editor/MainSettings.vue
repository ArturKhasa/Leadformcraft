<script setup>
import { computed } from 'vue';
import { auth } from '../../auth';
import { AVITO_GOALS, LEAD_GOAL } from '../../lib/analytics';
import { BUTTON_PRESETS, THEMES } from '../../lib/constants';
import { successLinkLabel } from '../../lib/successLink';
import ImagePicker from '../ImagePicker.vue';
import DateVariableHint from './DateVariableHint.vue';
import UrlField from '../UrlField.vue';

// Поля формы редактируются на месте: родитель следит за объектом и сохраняет изменения.
const props = defineProps({
    form: { type: Object, required: true },
});

const successLabel = computed(() => successLinkLabel(props.form.successUrl));

const COUNTERS = [
    {
        field: 'yandexMetrikaId',
        label: 'Яндекс Метрика',
        placeholder: 'Номер счётчика',
        hint: `В Метрике добавьте цель «JavaScript-событие» с идентификатором ${LEAD_GOAL}.`,
    },
    {
        field: 'vkPixelId',
        label: 'Пиксель VK Рекламы',
        placeholder: 'ID пикселя',
        hint: `В кабинете VK Рекламы добавьте пикселю событие с названием цели ${LEAD_GOAL}.`,
    },
    {
        field: 'avitoPixelId',
        label: 'Пиксель Авито',
        placeholder: 'ID пикселя',
        hint: `Заявка уходит целью ${AVITO_GOALS.lead}. Шаги формы: ответ на вопрос — ${AVITO_GOALS.option}, имя — ${AVITO_GOALS.name}, телефон — ${AVITO_GOALS.phone}, согласие — ${AVITO_GOALS.consent}.`,
    },
];

/** Номер счётчика — только цифры; пустое поле отключает счётчик. */
function setCounter(field, event) {
    const digits = event.target.value.replace(/\D/g, '').slice(0, 12);
    event.target.value = digits;
    props.form[field] = digits ? Number(digits) : null;
}
</script>

<template>
    <section class="card flex flex-col gap-4 p-5" aria-labelledby="main-settings-title">
        <h2 id="main-settings-title" class="text-base font-semibold text-neutral-900">Шапка и оформление</h2>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="form-company" class="label">Название компании</label>
                <input id="form-company" v-model="form.companyTitle" type="text" maxlength="100" class="input" />
            </div>
            <div>
                <label for="form-title" class="label">Заголовок</label>
                <input id="form-title" v-model="form.title" type="text" maxlength="150" class="input" />
            </div>
        </div>

        <div>
            <label for="form-description" class="label">Описание</label>
            <textarea id="form-description" v-model="form.description" rows="3" maxlength="2000" class="input" />
            <DateVariableHint class="mt-1.5" />
            <label class="mt-2 flex items-start gap-2 text-sm text-neutral-700">
                <input v-model="form.descriptionBelowForm" type="checkbox" class="mt-0.5 size-4 rounded border-neutral-300" />
                <span>
                    Показывать описание под формой
                    <span class="block text-xs text-neutral-500">Поля и кнопка встанут сразу под заголовком, описание — после кнопки.</span>
                </span>
            </label>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <ImagePicker v-model="form.avatarImageId" label="Аватар" round />
            <div>
                <ImagePicker v-if="form.coverEnabled" v-model="form.coverImageId" label="Обложка" />
                <label class="flex items-center gap-2 text-sm text-neutral-700" :class="form.coverEnabled ? 'mt-2' : ''">
                    <input v-model="form.coverEnabled" type="checkbox" class="size-4 rounded border-neutral-300" />
                    Показывать обложку
                </label>
            </div>
        </div>

        <fieldset>
            <legend class="label">Цветовая тема</legend>
            <div class="flex flex-wrap gap-2">
                <label v-for="theme in THEMES" :key="theme.code" class="cursor-pointer" :title="theme.label">
                    <input v-model="form.theme" type="radio" name="theme" :value="theme.code" class="peer sr-only" />
                    <span
                        class="block size-9 rounded-full ring-offset-2 peer-checked:ring-2 peer-checked:ring-brand-600 peer-focus-visible:ring-2 peer-focus-visible:ring-blue-500"
                        :style="{ background: theme.gradient }"
                    />
                    <span class="sr-only">{{ theme.label }}</span>
                </label>
            </div>
        </fieldset>

        <div>
            <label for="form-button" class="label">Текст кнопки</label>
            <input id="form-button" v-model="form.buttonText" type="text" maxlength="40" list="button-presets" class="input" />
            <datalist id="button-presets">
                <option v-for="preset in BUTTON_PRESETS" :key="preset" :value="preset" />
            </datalist>
            <p class="mt-1 text-xs text-neutral-500">Выберите готовый вариант из списка или введите свой.</p>
        </div>
    </section>

    <section class="card flex flex-col gap-4 p-5" aria-labelledby="success-settings-title">
        <h2 id="success-settings-title" class="text-base font-semibold text-neutral-900">Экран после отправки</h2>

        <div>
            <label for="form-success-title" class="label">Заголовок</label>
            <input id="form-success-title" v-model="form.successTitle" type="text" maxlength="150" class="input" />
        </div>
        <div>
            <label for="form-success-message" class="label">Сообщение</label>
            <textarea id="form-success-message" v-model="form.successMessage" rows="2" maxlength="1000" class="input" />
        </div>
        <UrlField id="form-success-url" v-model="form.successUrl" label="Кнопка-ссылка (необязательно)">
            <p class="mt-1 text-xs text-neutral-500">
                <template v-if="successLabel">Кнопка будет называться «{{ successLabel }}».</template>
                <template v-else>
                    Подпись кнопки определится по ссылке: сообщество или чат VK, канал или бот в Telegram и MAX, группа OK, сайт.
                </template>
            </p>
        </UrlField>
    </section>

    <section class="card flex flex-col gap-4 p-5" aria-labelledby="access-settings-title">
        <h2 id="access-settings-title" class="text-base font-semibold text-neutral-900">Доступ и согласие</h2>

        <label class="flex items-start gap-2 text-sm text-neutral-700">
            <input v-model="form.submitOnce" type="checkbox" class="mt-0.5 size-4 rounded border-neutral-300" />
            <span>
                Принимать только одну заявку от человека
                <span class="block text-xs text-neutral-500">Повтор определяется по браузеру, телефону и почте.</span>
            </span>
        </label>

        <label class="flex items-center gap-2 text-sm text-neutral-700">
            <input v-model="form.privacyEnabled" type="checkbox" class="size-4 rounded border-neutral-300" />
            Требовать согласие на обработку персональных данных
        </label>
        <UrlField v-if="form.privacyEnabled" id="form-privacy-url" v-model="form.privacyUrl" label="Ссылка на политику конфиденциальности" />
    </section>

    <section class="card flex flex-col gap-4 p-5" aria-labelledby="notify-settings-title">
        <h2 id="notify-settings-title" class="text-base font-semibold text-neutral-900">Уведомления</h2>

        <label class="flex items-start gap-2 text-sm text-neutral-700">
            <input v-model="form.notifyOnLead" type="checkbox" class="mt-0.5 size-4 rounded border-neutral-300" />
            <span>
                Присылать письмо о каждой заявке
                <span class="block text-xs text-neutral-500">
                    <template v-if="form.isOwn">Письма приходят на {{ auth.user?.email }}.</template>
                    <template v-else>Письма приходят автору формы{{ form.owner ? `: ${form.owner.email}` : '' }}.</template>
                </span>
            </span>
        </label>
    </section>

    <section class="card flex flex-col gap-4 p-5" aria-labelledby="counters-settings-title">
        <div>
            <h2 id="counters-settings-title" class="text-base font-semibold text-neutral-900">Счётчики рекламы</h2>
            <p class="mt-1 text-sm text-neutral-600">
                Открытие формы засчитается как просмотр, отправленная заявка — как цель
                <code class="rounded bg-neutral-100 px-1">{{ LEAD_GOAL }}</code> (у пикселя Авито названия целей свои).
            </p>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div v-for="counter in COUNTERS" :key="counter.field">
                <label :for="`form-${counter.field}`" class="label">{{ counter.label }}</label>
                <input
                    :id="`form-${counter.field}`"
                    :value="form[counter.field] ?? ''"
                    type="text"
                    inputmode="numeric"
                    maxlength="12"
                    :placeholder="counter.placeholder"
                    :aria-describedby="`form-${counter.field}-hint`"
                    class="input"
                    @input="setCounter(counter.field, $event)"
                />
                <p :id="`form-${counter.field}-hint`" class="mt-1 text-xs text-neutral-500">{{ counter.hint }}</p>
            </div>
        </div>
    </section>
</template>
