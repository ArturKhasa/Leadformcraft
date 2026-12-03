<script setup>
import { onMounted, ref } from 'vue';
import { docToHtml, domToDoc } from '../lib/richText';

const props = defineProps({
    modelValue: { type: Object, default: null },
    label: { type: String, default: 'Текст' },
});

const emit = defineEmits(['update:modelValue']);
const editor = ref(null);

const TOOLS = [
    { command: 'bold', label: 'Жирный', text: 'Ж', class: 'font-bold' },
    { command: 'italic', label: 'Курсив', text: 'К', class: 'italic' },
    { command: 'underline', label: 'Подчёркнутый', text: 'Ч', class: 'underline' },
    { command: 'strikeThrough', label: 'Зачёркнутый', text: 'З', class: 'line-through' },
    { command: 'formatBlock', value: 'h2', label: 'Заголовок', text: 'Заголовок' },
    { command: 'formatBlock', value: 'p', label: 'Обычный текст', text: 'Абзац' },
    { command: 'insertUnorderedList', label: 'Маркированный список', text: '• Список' },
    { command: 'insertOrderedList', label: 'Нумерованный список', text: '1. Список' },
];

// Содержимое выставляется один раз: дальше DOM редактора — источник правды, иначе прыгает курсор.
onMounted(() => {
    editor.value.innerHTML = docToHtml(props.modelValue);
    document.execCommand('defaultParagraphSeparator', false, 'p');
});

function sync() {
    emit('update:modelValue', domToDoc(editor.value));
}

function run(tool) {
    editor.value.focus();
    document.execCommand(tool.command, false, tool.value ?? null);
    sync();
}

function addLink() {
    const href = prompt('Адрес ссылки', 'https://');

    if (href && /^(https?:\/\/|mailto:|tel:)/i.test(href.trim())) {
        editor.value.focus();
        document.execCommand('createLink', false, href.trim());
        sync();
    }
}

function removeLink() {
    editor.value.focus();
    document.execCommand('unlink');
    sync();
}

function onPaste(event) {
    event.preventDefault();
    document.execCommand('insertText', false, event.clipboardData.getData('text/plain'));
}
</script>

<template>
    <div class="rounded-md border border-neutral-300 bg-white focus-within:border-neutral-900 focus-within:ring-2 focus-within:ring-neutral-900/20">
        <div class="flex flex-wrap gap-1 border-b border-neutral-200 p-1.5" role="toolbar" :aria-label="`Форматирование: ${label}`">
            <button
                v-for="tool in TOOLS"
                :key="tool.label"
                type="button"
                :title="tool.label"
                :aria-label="tool.label"
                class="min-w-8 rounded px-2 py-1 text-sm text-neutral-800 hover:bg-neutral-100"
                :class="tool.class"
                @mousedown.prevent
                @click="run(tool)"
            >
                {{ tool.text }}
            </button>
            <button type="button" class="rounded px-2 py-1 text-sm text-neutral-800 hover:bg-neutral-100" @mousedown.prevent @click="addLink">Ссылка</button>
            <button type="button" class="rounded px-2 py-1 text-sm text-neutral-800 hover:bg-neutral-100" @mousedown.prevent @click="removeLink">Убрать ссылку</button>
        </div>
        <div
            ref="editor"
            contenteditable="true"
            role="textbox"
            aria-multiline="true"
            :aria-label="label"
            class="rich-text min-h-24 px-3 py-2 outline-none"
            @input="sync"
            @paste="onPaste"
        />
    </div>
</template>
