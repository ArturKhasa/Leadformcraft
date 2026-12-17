<script setup>
import { computed, watch } from 'vue';
import { blockMeta, imageUrl, themeGradient } from '../../lib/constants';
import { RichTextView } from '../../lib/richText';
import { successLinkLabel } from '../../lib/successLink';
import { renderTemplate, renderTemplateDoc } from '../../lib/template';

const props = defineProps({
    form: { type: Object, required: true },
    values: { type: Object, required: true },
    errors: { type: Object, default: () => ({}) },
    screen: { type: String, default: 'form' },
    submitting: { type: Boolean, default: false },
    message: { type: String, default: '' },
    // Запрос номера и почты у соцсети (в мини-приложении): вызывается, когда человек нажимает на пустое поле.
    requestPhone: { type: Function, default: null },
    requestEmail: { type: Function, default: null },
});

const privacy = defineModel('privacy', { type: Boolean, default: false });
const emit = defineEmits(['submit', 'change']);

const gradient = computed(() => themeGradient(props.form.theme));
const coverImage = computed(() => imageUrl(props.form.coverImageId));
const avatarImage = computed(() => imageUrl(props.form.avatarImageId));
const today = new Date().toISOString().slice(0, 10);

// Переменные вида {{ now | date: "D MMMM" }} считаются от момента открытия формы.
const openedAt = new Date();
const text = (value) => renderTemplate(value, openedAt);

const visibleBlocks = computed(() =>
    (props.form.blocks ?? []).filter((block) => block.group !== 'contacts' || block.data.visibility !== 'hidden'),
);

// Описание уходит под форму только на экране с полями: после отправки оно остаётся в шапке.
const descriptionBelow = computed(() => Boolean(props.form.descriptionBelowForm) && props.screen === 'form');

const successLabel = computed(() => successLinkLabel(props.form.successUrl));

// Значения по умолчанию для блоков, которых ещё нет в ответах (в редакторе блоки появляются на лету).
watch(
    () => props.form.blocks,
    (blocks) => {
        for (const block of blocks ?? []) {
            if (block.type === 'ListOptions' && typeof props.values[block.id] !== 'object') {
                props.values[block.id] = { options: [], freeText: '' };
            } else if (block.group === 'contacts' && props.values[block.id] === undefined) {
                props.values[block.id] = '';
            }
        }
    },
    { immediate: true, deep: true },
);

// Контакт у соцсети спрашиваем один раз: после отказа человек спокойно вводит его сам.
const asked = new Set();

async function onFieldFocus(block, event) {
    const request = { InputPhone: props.requestPhone, InputEmail: props.requestEmail }[block.type];

    if (!request || asked.has(block.type) || props.values[block.id]) {
        return;
    }

    asked.add(block.type);

    // Убираем фокус, чтобы клавиатура не перекрывала окно мессенджера.
    const input = event.target;
    input.blur();

    const contact = await request();

    if (contact && !props.values[block.id]) {
        props.values[block.id] = contact;
        emit('change');
    } else {
        // Отказ или номер недоступен: возвращаем человека в поле для ручного ввода.
        input.focus();
    }
}

function isSelected(block, optionId) {
    return props.values[block.id]?.options.includes(optionId) ?? false;
}

function toggleOption(block, optionId) {
    const answer = props.values[block.id];

    if (block.data.canSelectSeveralOptions) {
        const index = answer.options.indexOf(optionId);
        index === -1 ? answer.options.push(optionId) : answer.options.splice(index, 1);
    } else {
        answer.options = answer.options[0] === optionId ? [] : [optionId];
    }

    emit('change');
}
</script>

<template>
    <div class="mx-auto w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-lg ring-1 ring-neutral-200">
        <!-- Загруженная обложка показывается целиком в пропорции 16:9: на баннерах обычно есть текст -->
        <img v-if="form.coverEnabled && coverImage" :src="coverImage" alt="" class="block aspect-video w-full object-cover" />
        <div v-else-if="form.coverEnabled" class="h-28" :style="{ background: gradient }" />

        <div class="flex flex-col gap-5 px-5 pb-6" :class="form.coverEnabled ? '' : 'pt-6'">
            <header class="flex flex-col gap-2">
                <!-- Аватар и подпись стоят под обложкой, не поверх неё: иначе они закрывают баннер и сами не читаются -->
                <div v-if="avatarImage || form.companyTitle" class="mt-4 flex items-center gap-3">
                    <img v-if="avatarImage" :src="avatarImage" alt="" class="size-12 shrink-0 rounded-full bg-neutral-100 object-cover ring-1 ring-neutral-200" />
                    <span v-if="form.companyTitle" class="min-w-0 text-sm leading-snug font-medium text-neutral-600">{{ form.companyTitle }}</span>
                </div>
                <h1 v-if="form.title" class="text-xl font-semibold text-neutral-900" :class="!avatarImage && !form.companyTitle ? 'mt-5' : ''">
                    {{ text(form.title) }}
                </h1>
                <p v-if="form.description && !descriptionBelow" class="whitespace-pre-line text-[15px] text-neutral-600">{{ text(form.description) }}</p>
            </header>

            <div v-if="screen === 'success'" class="flex flex-col items-center gap-3 py-8 text-center" role="status">
                <span class="flex size-14 items-center justify-center rounded-full text-2xl text-white" :style="{ background: gradient }">✓</span>
                <h2 class="text-lg font-semibold text-neutral-900">{{ text(form.successTitle) }}</h2>
                <p v-if="form.successMessage" class="whitespace-pre-line text-neutral-600">{{ text(form.successMessage) }}</p>
                <a
                    v-if="successLabel"
                    :href="form.successUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="mt-2 w-full rounded-xl px-4 py-3 font-medium text-white"
                    :style="{ background: gradient }"
                >
                    {{ successLabel }}
                </a>
            </div>

            <div v-else-if="screen === 'already'" class="py-8 text-center" role="status">
                <h2 class="text-lg font-semibold text-neutral-900">Вы уже отправили эту форму</h2>
                <p class="mt-2 text-neutral-600">Повторная отправка недоступна.</p>
            </div>

            <form v-else novalidate class="flex flex-col gap-5" @submit.prevent="emit('submit')">
                <template v-for="block in visibleBlocks" :key="block.id">
                    <RichTextView v-if="block.type === 'Text'" :doc="renderTemplateDoc(block.data.doc, openedAt)" />

                    <div v-else-if="block.type === 'Images'" class="flex flex-col gap-3">
                        <img v-for="id in block.data.images" :key="id" :src="imageUrl(id)" alt="" class="w-full rounded-xl" />
                    </div>

                    <fieldset v-else-if="block.type === 'ListOptions'" class="flex flex-col gap-2">
                        <legend class="mb-2 text-sm font-medium text-neutral-800">
                            {{ block.data.name || 'Вопрос' }}
                            <span v-if="block.data.required" class="text-red-600" aria-hidden="true">*</span>
                        </legend>
                        <div :class="block.data.optionsWithImages ? 'grid grid-cols-2 gap-2' : 'flex flex-col gap-2'">
                            <label
                                v-for="option in block.data.options"
                                :key="option.id"
                                class="flex cursor-pointer gap-3 rounded-xl border p-3 text-[15px] text-neutral-900 has-focus-visible:ring-2 has-focus-visible:ring-neutral-900/30"
                                :class="[
                                    isSelected(block, option.id) ? 'border-neutral-900 bg-neutral-50' : 'border-neutral-300',
                                    block.data.optionsWithImages ? 'flex-col' : 'items-center',
                                ]"
                            >
                                <img
                                    v-if="block.data.optionsWithImages && option.imageId"
                                    :src="imageUrl(option.imageId)"
                                    alt=""
                                    class="aspect-square w-full rounded-lg object-cover"
                                />
                                <span class="flex items-center gap-3">
                                    <input
                                        :type="block.data.canSelectSeveralOptions ? 'checkbox' : 'radio'"
                                        :name="block.id"
                                        :checked="isSelected(block, option.id)"
                                        class="size-4 shrink-0 accent-neutral-900"
                                        @click="toggleOption(block, option.id)"
                                    />
                                    {{ option.label }}
                                </span>
                            </label>
                        </div>
                        <input
                            v-if="block.data.canFreeText"
                            v-model="values[block.id].freeText"
                            type="text"
                            maxlength="1000"
                            placeholder="Свой вариант"
                            aria-label="Свой вариант"
                            class="input rounded-xl py-3"
                            @input="emit('change')"
                        />
                        <p v-if="errors[block.id]" class="text-sm text-red-600" role="alert">{{ errors[block.id] }}</p>
                    </fieldset>

                    <div v-else>
                        <label :for="`field-${block.id}`" class="mb-1 block text-sm font-medium text-neutral-800">
                            {{ blockMeta(block.type).label }}
                            <span v-if="block.data.required" class="text-red-600" aria-hidden="true">*</span>
                        </label>
                        <input
                            :id="`field-${block.id}`"
                            v-model="values[block.id]"
                            :type="blockMeta(block.type).inputType"
                            :autocomplete="blockMeta(block.type).autocomplete"
                            :placeholder="blockMeta(block.type).placeholder"
                            :max="block.type === 'InputBirthday' ? today : null"
                            :required="block.data.required"
                            :aria-invalid="Boolean(errors[block.id])"
                            :aria-describedby="errors[block.id] ? `error-${block.id}` : null"
                            maxlength="255"
                            class="input rounded-xl py-3 text-base"
                            :class="errors[block.id] ? 'border-red-500' : ''"
                            @input="emit('change')"
                            @focus="onFieldFocus(block, $event)"
                        />
                        <p v-if="errors[block.id]" :id="`error-${block.id}`" class="mt-1 text-sm text-red-600" role="alert">
                            {{ errors[block.id] }}
                        </p>
                    </div>
                </template>

                <div v-if="form.privacyEnabled">
                    <label class="flex items-start gap-3 text-sm text-neutral-600">
                        <input v-model="privacy" type="checkbox" class="mt-0.5 size-4 shrink-0 accent-neutral-900" />
                        <span>
                            Я соглашаюсь на
                            <a v-if="form.privacyUrl" :href="form.privacyUrl" target="_blank" rel="noopener noreferrer" class="underline">
                                обработку персональных данных
                            </a>
                            <template v-else>обработку персональных данных</template>
                        </span>
                    </label>
                    <p v-if="errors.privacy" class="mt-1 text-sm text-red-600" role="alert">{{ errors.privacy }}</p>
                </div>

                <p v-if="message" class="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700" role="alert">{{ message }}</p>

                <button
                    type="submit"
                    :disabled="submitting"
                    class="w-full rounded-xl px-4 py-3 text-base font-medium text-white disabled:opacity-60"
                    :style="{ background: gradient }"
                >
                    {{ submitting ? 'Отправляем…' : form.buttonText }}
                </button>
            </form>

            <p v-if="form.description && descriptionBelow" class="whitespace-pre-line text-[15px] text-neutral-600">{{ text(form.description) }}</p>
        </div>
    </div>
</template>
