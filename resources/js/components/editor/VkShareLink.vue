<script setup>
import { computed, reactive } from 'vue';
import { buildVkHash } from '../../lib/vk';

/** Ссылка на форму в мини-приложении VK или в том же приложении в Одноклассниках. */
const props = defineProps({
    form: { type: Object, required: true },
    // Адрес приложения: https://vk.com/app123 или https://ok.ru/app/123
    appUrl: { type: String, required: true },
    network: { type: String, required: true },
    isVk: { type: Boolean, default: false },
});

const emit = defineEmits(['copy']);

const UTM_FIELDS = [
    { key: 'source', label: 'utm_source', placeholder: 'vk_ads' },
    { key: 'medium', label: 'utm_medium', placeholder: 'ocpm' },
    { key: 'campaign', label: 'utm_campaign', placeholder: 'winter_sale' },
    { key: 'content', label: 'utm_content', placeholder: 'post_1' },
    { key: 'term', label: 'utm_term', placeholder: '' },
];

const utm = reactive({ source: '', medium: '', campaign: '', content: '', term: '' });
const link = computed(() => `${props.appUrl}#${buildVkHash(props.form.id, utm)}`);
</script>

<template>
    <section class="card flex flex-col gap-3 p-5">
        <h2 class="text-base font-semibold text-neutral-900">Мини-приложение {{ network }}</h2>
        <p class="text-sm text-neutral-600">
            Форма откроется внутри {{ network }}, не уводя человека в браузер: имя подставится из профиля, телефон и почту он отдаст одним нажатием, а в
            заявке сохранится ссылка на его страницу.
        </p>

        <div class="flex gap-2">
            <input :value="link" readonly :aria-label="`Ссылка на форму в ${network}`" class="input" @focus="$event.target.select()" />
            <button type="button" class="btn btn-primary shrink-0" @click="emit('copy', link, $event)">Копировать</button>
        </div>

        <details class="text-sm">
            <summary class="cursor-pointer rounded-sm font-medium text-neutral-800">UTM-метки для этой ссылки</summary>
            <div class="mt-3 flex flex-col gap-3">
                <p class="text-xs text-neutral-500">
                    Заполните нужные метки — они допишутся в конец ссылки и сохранятся в заявке. Вместо набора меток можно дописать к ссылке одну короткую:
                    <code class="rounded bg-neutral-100 px-1">&amp;ref=post_1</code> — она сохранится как utm_content.
                </p>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div v-for="field in UTM_FIELDS" :key="field.key">
                        <label :for="`share-${network}-utm-${field.key}`" class="label">{{ field.label }}</label>
                        <input :id="`share-${network}-utm-${field.key}`" v-model.trim="utm[field.key]" type="text" maxlength="255" :placeholder="field.placeholder" class="input" />
                    </div>
                </div>
            </div>
        </details>

        <ul v-if="isVk" class="flex list-disc flex-col gap-1.5 pl-5 text-xs text-neutral-500">
            <li>Подходит для постов, каналов, чатов, меню и кнопки действия сообщества, VK Рекламы и VK AdBlogger.</li>
            <li>
                В постах, чатах и рекламе не сокращайте ссылку через vk.cc и другие сокращатели: она откроется в браузере, а не в мини-приложении. Компактный
                вид даёт разметка <code class="rounded bg-neutral-100 px-1">[ссылка|текст]</code>.
            </li>
            <li>В меню и виджете сообщества, наоборот, сократите её через vk.cc.</li>
            <li>В VK Рекламе включите «Добавлять UTM-метки автоматически» — метки допишутся к ссылке сами.</li>
        </ul>
        <p v-else class="text-xs text-neutral-500">Подходит для постов и чатов в Одноклассниках. Не сокращайте ссылку: иначе она откроется в браузере.</p>
    </section>
</template>
