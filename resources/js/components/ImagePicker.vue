<script setup>
import { ref } from 'vue';
import api from '../api';
import { imageUrl } from '../lib/constants';
import { errorMessage } from '../lib/format';

defineProps({
    label: { type: String, required: true },
    round: { type: Boolean, default: false },
});

const model = defineModel({ type: String, default: null });

const input = ref(null);
const uploading = ref(false);
const message = ref('');

async function onFile(event) {
    const [file] = event.target.files;
    event.target.value = '';

    if (!file) {
        return;
    }

    uploading.value = true;
    message.value = '';

    try {
        const body = new FormData();
        body.append('file', file);
        const { data } = await api.post('/images', body);
        model.value = data.id;
    } catch (error) {
        message.value = errorMessage(error, 'Не удалось загрузить изображение.');
    } finally {
        uploading.value = false;
    }
}
</script>

<template>
    <div>
        <span class="label">{{ label }}</span>
        <div class="flex items-center gap-3">
            <img
                v-if="model"
                :src="imageUrl(model)"
                alt=""
                class="size-14 shrink-0 border border-neutral-200 object-cover"
                :class="round ? 'rounded-full' : 'rounded-md'"
            />
            <button type="button" class="btn" :disabled="uploading" @click="input.click()">
                {{ uploading ? 'Загрузка…' : model ? 'Заменить' : 'Загрузить' }}
            </button>
            <button v-if="model" type="button" class="btn" @click="model = null">Убрать</button>
            <input ref="input" type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="hidden" :aria-label="label" @change="onFile" />
        </div>
        <p v-if="message" class="mt-1 text-sm text-red-600" role="alert">{{ message }}</p>
    </div>
</template>
