<script setup>
import { ref, watch } from 'vue';
import { isHttpUrl } from '../lib/successLink';

defineProps({
    id: { type: String, required: true },
    label: { type: String, required: true },
    placeholder: { type: String, default: 'https://' },
});

// В модель попадает только корректная ссылка или null — недописанный адрес не уходит на сервер.
const model = defineModel({ type: String, default: null });

const text = ref(model.value ?? '');
const invalid = ref(false);

watch(model, (value) => {
    if ((value ?? '') !== text.value.trim() && !invalid.value) {
        text.value = value ?? '';
    }
});

function onInput() {
    const value = text.value.trim();
    invalid.value = value !== '' && !isHttpUrl(value);

    if (!invalid.value) {
        model.value = value || null;
    }
}
</script>

<template>
    <div>
        <label :for="id" class="label">{{ label }}</label>
        <input
            :id="id"
            v-model="text"
            type="url"
            inputmode="url"
            maxlength="2048"
            :placeholder="placeholder"
            :aria-invalid="invalid"
            :aria-describedby="invalid ? `${id}-error` : null"
            class="input"
            :class="invalid ? 'border-red-500' : ''"
            @input="onInput"
        />
        <p v-if="invalid" :id="`${id}-error`" class="mt-1 text-sm text-red-600">Ссылка должна начинаться с https:// или http://</p>
        <slot />
    </div>
</template>
