<script setup>
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import api from '../api';
import { errorMessage, plural } from '../lib/format';

/** Доступность и остаток попыток: { enabled, limit, remaining }. */
const quota = defineModel('quota', { type: Object, default: null });
const emit = defineEmits(['cloned']);

const EXAMPLES = [
    'Убери фамилию и добавь поле «Почта»',
    'Добавь вопрос «Когда удобно созвониться?» с вариантами',
    'Перепиши заголовок и описание под акцию к Новому году',
    'Сделай зелёную тему и нарисуй новую обложку',
];

const router = useRouter();
const dialog = ref(null);
const source = ref(null);
const prompt = ref('');
const working = ref(false);
const message = ref('');
// Ответ сервера после клонирования: новая форма и отчёт нейросети.
const result = ref(null);

const exhausted = computed(() => quota.value !== null && quota.value.remaining <= 0);

function open(form) {
    source.value = form;
    prompt.value = '';
    message.value = '';
    result.value = null;
    dialog.value.showModal();
}

async function apply() {
    if (working.value || !prompt.value.trim()) {
        return;
    }

    working.value = true;
    message.value = '';

    try {
        const { data } = await api.post(`/forms/${source.value.id}/ai-clone`, { prompt: prompt.value.trim() });
        result.value = data;
        quota.value = data.quota;
        emit('cloned', data.data);
    } catch (error) {
        message.value = errorMessage(error, 'Не удалось клонировать форму. Попробуйте ещё раз.');
    } finally {
        working.value = false;
    }
}

// Пока нейросеть работает, окно не закрывается: иначе отчёт о копии потеряется.
function onCancel(event) {
    if (working.value) {
        event.preventDefault();
    }
}

function openCopy() {
    dialog.value.close();
    router.push({ name: 'form', params: { id: result.value.data.id } });
}

defineExpose({ open });
</script>

<template>
    <dialog
        ref="dialog"
        class="m-auto w-full max-w-lg overflow-hidden rounded-2xl p-0 backdrop:bg-neutral-950/50"
        aria-labelledby="ai-clone-title"
        @cancel="onCancel"
    >
        <div class="bg-linear-to-r from-brand-600 to-fuchsia-500 px-6 py-5 text-white">
            <h2 id="ai-clone-title" class="flex items-center gap-2 text-xl font-bold">
                <svg viewBox="0 0 24 24" class="size-6 shrink-0" fill="currentColor" aria-hidden="true">
                    <path d="M9.5 2.5 11.6 8a2 2 0 0 0 1.2 1.2l5.5 2.1-5.5 2.1a2 2 0 0 0-1.2 1.2L9.5 20l-2.1-5.4a2 2 0 0 0-1.2-1.2L.8 11.3l5.4-2.1A2 2 0 0 0 7.4 8l2.1-5.5ZM19 1l.9 2.4a1 1 0 0 0 .6.6L23 5l-2.5.9a1 1 0 0 0-.6.6L19 9l-.9-2.5a1 1 0 0 0-.6-.6L15 5l2.5-1a1 1 0 0 0 .6-.6L19 1Zm0 14 .9 2.4a1 1 0 0 0 .6.6l2.5 1-2.5.9a1 1 0 0 0-.6.6L19 23l-.9-2.5a1 1 0 0 0-.6-.6L15 19l2.5-1a1 1 0 0 0 .6-.6L19 15Z" />
                </svg>
                {{ result ? 'Копия готова' : 'Клонировать с ИИ' }}
            </h2>
            <p v-if="source" class="mt-1 truncate text-sm text-white/85">
                {{ result ? `«${result.data.name}»` : `Исходная форма: «${source.name}»` }}
            </p>
        </div>

        <!-- Отчёт нейросети -->
        <div v-if="result" class="flex max-h-[70vh] flex-col gap-4 overflow-y-auto p-6">
            <p v-if="result.report.summary" class="text-neutral-900">{{ result.report.summary }}</p>

            <section v-if="result.report.done.length">
                <h3 class="text-sm font-semibold text-green-800">Получилось</h3>
                <ul class="mt-1.5 flex flex-col gap-1.5 text-sm text-neutral-800">
                    <li v-for="line in result.report.done" :key="line" class="flex gap-2">
                        <svg viewBox="0 0 20 20" class="mt-0.5 size-4 shrink-0 text-green-600" fill="currentColor" aria-hidden="true">
                            <path d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0L3.3 9.7a1 1 0 1 1 1.4-1.4l3.8 3.8 6.8-6.8a1 1 0 0 1 1.4 0Z" />
                        </svg>
                        <span>{{ line }}</span>
                    </li>
                </ul>
            </section>

            <section v-if="result.report.failed.length" class="rounded-lg bg-red-50 p-3">
                <h3 class="text-sm font-semibold text-red-800">Не получилось</h3>
                <ul class="mt-1.5 flex flex-col gap-1.5 text-sm text-red-900">
                    <li v-for="line in result.report.failed" :key="line" class="flex gap-2">
                        <svg viewBox="0 0 20 20" class="mt-0.5 size-4 shrink-0 text-red-600" fill="currentColor" aria-hidden="true">
                            <path d="M5.3 5.3a1 1 0 0 1 1.4 0L10 8.6l3.3-3.3a1 1 0 1 1 1.4 1.4L11.4 10l3.3 3.3a1 1 0 0 1-1.4 1.4L10 11.4l-3.3 3.3a1 1 0 0 1-1.4-1.4L8.6 10 5.3 6.7a1 1 0 0 1 0-1.4Z" />
                        </svg>
                        <span>{{ line }}</span>
                    </li>
                </ul>
            </section>

            <section v-if="result.report.comments.length" class="rounded-lg bg-brand-50 p-3">
                <h3 class="text-sm font-semibold text-brand-800">Комментарии</h3>
                <ul class="mt-1.5 flex list-disc flex-col gap-1 pl-5 text-sm text-neutral-800">
                    <li v-for="line in result.report.comments" :key="line">{{ line }}</li>
                </ul>
            </section>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <p v-if="quota" class="text-xs text-neutral-500">Осталось сегодня: {{ quota.remaining }} из {{ quota.limit }}</p>
                <div class="ml-auto flex gap-2">
                    <button type="button" class="btn" @click="dialog.close()">Закрыть</button>
                    <button type="button" class="btn btn-primary" @click="openCopy">Открыть копию</button>
                </div>
            </div>
        </div>

        <!-- Просьба к нейросети -->
        <form v-else class="flex flex-col gap-4 p-6" @submit.prevent="apply">
            <div>
                <label for="ai-clone-prompt" class="label">Что изменить в копии?</label>
                <textarea
                    id="ai-clone-prompt"
                    v-model="prompt"
                    rows="4"
                    maxlength="1000"
                    class="input resize-y"
                    placeholder="Например: убери отчество, добавь вопрос про бюджет и нарисуй новую обложку в тёплых тонах"
                    :disabled="working || exhausted"
                />
                <p class="mt-1 text-xs text-neutral-500">
                    Нейросеть может менять тексты, поля, вопросы, тему и рисовать обложку или аватар. Исходная форма не изменится.
                </p>
            </div>

            <div v-if="!working && !exhausted" class="flex flex-wrap gap-1.5">
                <button
                    v-for="example in EXAMPLES"
                    :key="example"
                    type="button"
                    class="rounded-full border border-brand-200 bg-brand-50 px-2.5 py-1 text-left text-xs text-brand-800 hover:border-brand-400"
                    @click="prompt = example"
                >
                    {{ example }}
                </button>
            </div>

            <p v-if="working" role="status" class="flex items-center gap-2 rounded-lg bg-brand-50 px-3 py-2 text-sm text-brand-800">
                <svg viewBox="0 0 24 24" class="size-4 shrink-0 animate-spin" fill="none" stroke="currentColor" stroke-width="3" aria-hidden="true">
                    <path d="M12 3a9 9 0 1 0 9 9" stroke-linecap="round" />
                </svg>
                Нейросеть собирает копию. Обычно это занимает 10–30 секунд, с картинкой — чуть дольше.
            </p>
            <p v-if="message" role="alert" class="rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">{{ message }}</p>
            <p v-if="exhausted" class="rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">
                На сегодня клонирования с ИИ закончились: доступно {{ plural(quota.limit, 'раз', 'раза', 'раз') }} в сутки. Счётчик обнулится в полночь по Москве.
            </p>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <p v-if="quota" class="text-xs text-neutral-500">Осталось сегодня: {{ quota.remaining }} из {{ quota.limit }}</p>
                <div class="ml-auto flex gap-2">
                    <button type="button" class="btn" :disabled="working" @click="dialog.close()">Отмена</button>
                    <button type="submit" class="btn btn-ai" :disabled="working || exhausted || prompt.trim().length < 3">
                        {{ working ? 'Применяем…' : 'Применить' }}
                    </button>
                </div>
            </div>
        </form>
    </dialog>
</template>
