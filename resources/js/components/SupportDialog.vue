<script setup>
import { onMounted, ref } from 'vue';
import api from '../api';

const MESSENGERS = {
    telegram: { name: 'Telegram', hint: 'Откроется чат с ботом поддержки' },
    max: { name: 'MAX', hint: 'Откроется чат с ботом поддержки' },
};

const dialog = ref(null);
// Мессенджеры, в которых сервис принимает обращения; пока их нет, кнопка не показывается.
const channels = ref([]);

onMounted(async () => {
    try {
        const { data } = await api.get('/support');
        channels.value = data.channels.filter((channel) => MESSENGERS[channel.platform]);
    } catch {
        // Без поддержки кабинет работает как обычно.
    }
});
</script>

<template>
    <button v-if="channels.length" type="button" class="btn" aria-haspopup="dialog" @click="dialog.showModal()">Поддержка</button>

    <dialog ref="dialog" class="m-auto w-full max-w-sm rounded-xl p-6 backdrop:bg-neutral-950/50" aria-labelledby="support-title">
        <h2 id="support-title" class="text-xl font-bold text-neutral-950">Написать в поддержку</h2>
        <p class="mt-1 text-sm text-neutral-600">Выберите мессенджер. Оператор увидит, из какого аккаунта вы пишете, и ответит в том же чате.</p>

        <ul class="mt-4 flex flex-col gap-2">
            <li v-for="channel in channels" :key="channel.platform">
                <a
                    :href="channel.link"
                    target="_blank"
                    rel="noopener"
                    class="flex items-center justify-between gap-3 rounded-lg border border-neutral-200 px-4 py-3 hover:border-brand-600 hover:bg-brand-50"
                    @click="dialog.close()"
                >
                    <span>
                        <span class="block font-semibold text-neutral-950">{{ MESSENGERS[channel.platform].name }}</span>
                        <span class="block text-xs text-neutral-600">{{ MESSENGERS[channel.platform].hint }}</span>
                    </span>
                    <svg viewBox="0 0 20 20" class="size-4 shrink-0 text-neutral-500" fill="currentColor" aria-hidden="true">
                        <path d="M7.3 5.3a1 1 0 0 1 1.4 0l4 4a1 1 0 0 1 0 1.4l-4 4a1 1 0 1 1-1.4-1.4L10.6 10 7.3 6.7a1 1 0 0 1 0-1.4Z" />
                    </svg>
                </a>
            </li>
        </ul>

        <div class="mt-5 flex justify-end">
            <button type="button" class="btn" @click="dialog.close()">Закрыть</button>
        </div>
    </dialog>
</template>
