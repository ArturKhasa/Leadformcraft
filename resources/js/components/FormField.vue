<script setup>
defineProps({
    id: { type: String, required: true },
    label: { type: String, required: true },
    type: { type: String, default: 'text' },
    autocomplete: { type: String, default: null },
    errors: { type: Array, default: () => [] },
});

const model = defineModel({ type: String, default: '' });
</script>

<template>
    <div class="mb-4">
        <label :for="id" class="mb-1 block text-sm font-medium text-neutral-700">{{ label }}</label>
        <input
            :id="id"
            v-model="model"
            :type="type"
            :name="id"
            :autocomplete="autocomplete"
            :aria-invalid="errors.length > 0"
            :aria-describedby="errors.length ? `${id}-error` : null"
            required
            class="block w-full rounded-md border px-3 py-2 text-neutral-900 outline-none focus:ring-2 focus:ring-neutral-900/20"
            :class="errors.length ? 'border-red-500' : 'border-neutral-300 focus:border-neutral-900'"
        />
        <p v-if="errors.length" :id="`${id}-error`" class="mt-1 text-sm text-red-600">{{ errors[0] }}</p>
    </div>
</template>
