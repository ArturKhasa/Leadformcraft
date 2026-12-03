<script setup>
defineProps({
    title: { type: String, required: true },
});
</script>

<template>
    <main class="flex min-h-screen items-center justify-center bg-neutral-50 p-6">
        <div class="w-full max-w-sm">
            <p class="mb-6 text-center text-sm font-medium tracking-wide text-neutral-500">LeadFormConstructor</p>
            <div class="rounded-xl border border-neutral-200 bg-white p-6 shadow-sm">
                <h1 class="mb-6 text-xl font-semibold text-neutral-900">{{ title }}</h1>
                <slot />
            </div>
            <p class="mt-4 text-center text-sm text-neutral-600">
                <slot name="footer" />
            </p>
        </div>
    </main>
</template>
