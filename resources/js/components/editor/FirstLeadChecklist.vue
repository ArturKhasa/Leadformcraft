<script setup>
import { computed } from 'vue';
import { auth } from '../../auth';

// Путь до первой заявки: виден, пока в форме нет ни одной отправленной заявки.
const props = defineProps({
    form: { type: Object, required: true },
});

defineEmits(['share']);

const steps = computed(() => [
    { code: 'build', title: 'Соберите форму', done: true, text: 'Имя и телефон уже добавлены. Остальные поля и оформление — по желанию.' },
    {
        code: 'share',
        title: 'Разместите ссылку',
        done: props.form.viewsCount > 0,
        text: 'Сайт, MAX, Telegram, ВКонтакте — ссылки и инструкции собраны на вкладке «Поделиться».',
    },
    {
        code: 'lead',
        title: 'Получите первую заявку',
        done: false,
        text: props.form.notifyOnLead
            ? `Отправьте тестовую заявку сами — она появится на вкладке «Заявки» и придёт на ${auth.user?.email ?? 'вашу почту'}.`
            : 'Отправьте тестовую заявку сами — она появится на вкладке «Заявки».',
    },
]);

// Первый невыполненный шаг подсвечен: по нему понятно, что делать сейчас.
const current = computed(() => steps.value.find((step) => !step.done)?.code);
</script>

<template>
    <section class="card mt-5 p-5" aria-labelledby="first-lead-title">
        <h2 id="first-lead-title" class="text-base font-semibold text-neutral-900">Три шага до первой заявки</h2>

        <ol class="mt-4 grid gap-4 md:grid-cols-3">
            <li v-for="(step, index) in steps" :key="step.code" class="flex gap-3" :aria-current="step.code === current ? 'step' : undefined">
                <span
                    class="flex size-7 shrink-0 items-center justify-center rounded-full text-sm font-semibold"
                    :class="step.done ? 'bg-green-100 text-green-800' : step.code === current ? 'bg-brand-600 text-white' : 'bg-neutral-100 text-neutral-500'"
                    aria-hidden="true"
                >
                    {{ step.done ? '✓' : index + 1 }}
                </span>
                <div class="min-w-0">
                    <h3 class="text-sm font-semibold" :class="step.done ? 'text-neutral-500' : 'text-neutral-900'">
                        {{ step.title }}
                        <span v-if="step.done" class="sr-only">— готово</span>
                    </h3>
                    <p class="mt-1 text-sm text-neutral-600">{{ step.text }}</p>
                    <button v-if="step.code === 'share'" type="button" class="btn mt-2" :class="step.code === current ? 'btn-primary' : ''" @click="$emit('share')">
                        Как разместить
                    </button>
                    <a
                        v-if="step.code === 'lead'"
                        :href="form.publicUrl"
                        target="_blank"
                        rel="noopener"
                        class="btn mt-2"
                        :class="step.code === current ? 'btn-primary' : ''"
                    >
                        Отправить тестовую заявку
                    </a>
                </div>
            </li>
        </ol>
    </section>
</template>
