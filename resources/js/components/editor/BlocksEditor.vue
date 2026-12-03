<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import api from '../../api';
import { BLOCK_CATALOG, BLOCK_GROUPS, blockMeta, imageUrl, newId } from '../../lib/constants';
import { errorMessage } from '../../lib/format';
import { debounceByKey } from '../../lib/saving';
import ImagePicker from '../ImagePicker.vue';
import RichTextEditor from '../RichTextEditor.vue';
import DateVariableHint from './DateVariableHint.vue';

const props = defineProps({
    form: { type: Object, required: true },
    track: { type: Function, required: true },
});

const blocksUrl = `/forms/${props.form.id}/blocks`;
const message = ref('');
const busy = ref(false);
const newImage = ref({});

const saver = debounceByKey((block) => props.track(api.patch(`${blocksUrl}/${block.id}`, { data: block.data })));

onBeforeUnmount(() => saver.flush());

const usedContacts = computed(() => new Set(props.form.blocks.filter((block) => block.group === 'contacts').map((block) => block.type)));

function changed(block) {
    saver.schedule(block.id, block);
}

async function run(action) {
    busy.value = true;
    message.value = '';

    try {
        await saver.flush();
        await props.track(action());
    } catch (error) {
        message.value = errorMessage(error);
    } finally {
        busy.value = false;
    }
}

function add(type) {
    return run(async () => {
        const { data } = await api.post(blocksUrl, { types: [type] });
        const known = new Set(props.form.blocks.map((block) => block.id));
        props.form.blocks.push(...data.data.filter((block) => !known.has(block.id)));
    });
}

function remove(block) {
    if (!confirm(`Удалить блок «${title(block)}»?`)) {
        return;
    }

    saver.cancel(block.id);

    return run(async () => {
        await api.delete(`${blocksUrl}/${block.id}`);
        props.form.blocks.splice(props.form.blocks.indexOf(block), 1);
    });
}

function move(index, shift) {
    const blocks = props.form.blocks;
    const target = index + shift;

    if (target < 0 || target >= blocks.length) {
        return;
    }

    blocks.splice(target, 0, blocks.splice(index, 1)[0]);

    return run(() => api.post(`${blocksUrl}/reorder`, { ids: blocks.map((block) => block.id) }));
}

function title(block) {
    return block.type === 'ListOptions' ? block.data.name || 'Вопрос без названия' : blockMeta(block.type).label;
}

function addOption(block) {
    block.data.options.push({ id: newId(), label: '', imageId: null });
    changed(block);
}

function removeOption(block, index) {
    block.data.options.splice(index, 1);
    changed(block);
}

function addImage(block, id) {
    if (id) {
        block.data.images.push(id);
        newImage.value[block.id] = null;
        changed(block);
    }
}

function removeImage(block, index) {
    block.data.images.splice(index, 1);
    changed(block);
}
</script>

<template>
    <section class="card flex flex-col gap-4 p-5" aria-labelledby="blocks-title">
        <h2 id="blocks-title" class="text-base font-semibold text-neutral-900">Поля и блоки</h2>

        <p v-if="message" role="alert" class="rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">{{ message }}</p>
        <p v-if="!form.blocks.length" class="text-sm text-neutral-500">В форме пока нет блоков — добавьте их ниже.</p>

        <ol class="flex flex-col gap-3">
            <li v-for="(block, index) in form.blocks" :key="block.id" class="rounded-lg border border-neutral-200">
                <div class="flex items-center gap-2 border-b border-neutral-200 bg-neutral-50 px-3 py-2">
                    <span class="min-w-0 flex-1 truncate text-sm font-medium text-neutral-900">{{ title(block) }}</span>
                    <span v-if="block.group !== 'contacts'" class="hidden text-xs text-neutral-500 sm:inline">{{ blockMeta(block.type).label }}</span>
                    <button type="button" class="btn px-2" :disabled="busy || index === 0" :aria-label="`Поднять блок «${title(block)}»`" @click="move(index, -1)">↑</button>
                    <button
                        type="button"
                        class="btn px-2"
                        :disabled="busy || index === form.blocks.length - 1"
                        :aria-label="`Опустить блок «${title(block)}»`"
                        @click="move(index, 1)"
                    >
                        ↓
                    </button>
                    <button type="button" class="btn btn-danger px-2" :disabled="busy" :aria-label="`Удалить блок «${title(block)}»`" @click="remove(block)">✕</button>
                </div>

                <div class="flex flex-col gap-3 p-3">
                    <template v-if="block.group === 'contacts'">
                        <div class="flex flex-wrap gap-x-6 gap-y-2 text-sm text-neutral-700">
                            <label class="flex items-center gap-2">
                                <input v-model="block.data.required" type="checkbox" class="size-4 rounded border-neutral-300" :disabled="block.data.visibility === 'hidden'" @change="changed(block)" />
                                Обязательное
                            </label>
                            <label class="flex items-center gap-2">
                                <input
                                    v-model="block.data.visibility"
                                    type="checkbox"
                                    true-value="hidden"
                                    false-value="visible"
                                    class="size-4 rounded border-neutral-300"
                                    @change="changed(block)"
                                />
                                Скрытое
                            </label>
                        </div>
                        <p v-if="block.data.visibility === 'hidden'" class="text-xs text-neutral-500">
                            Посетитель не видит поле. Значение берётся из ссылки:
                            <code class="rounded bg-neutral-100 px-1">?{{ blockMeta(block.type).param }}=…</code>
                        </p>
                    </template>

                    <template v-else-if="block.type === 'ListOptions'">
                        <div>
                            <label :for="`question-${block.id}`" class="label">Вопрос</label>
                            <input :id="`question-${block.id}`" v-model="block.data.name" type="text" maxlength="255" class="input" @input="changed(block)" />
                        </div>

                        <fieldset class="flex flex-col gap-2">
                            <legend class="label">Варианты ответа</legend>
                            <div v-for="(option, optionIndex) in block.data.options" :key="option.id" class="flex flex-wrap items-end gap-2">
                                <input
                                    v-model="option.label"
                                    type="text"
                                    maxlength="255"
                                    :aria-label="`Вариант ${optionIndex + 1}`"
                                    :placeholder="`Вариант ${optionIndex + 1}`"
                                    class="input min-w-40 flex-1"
                                    @input="changed(block)"
                                />
                                <ImagePicker
                                    v-if="block.data.optionsWithImages"
                                    v-model="option.imageId"
                                    :label="`Картинка варианта ${optionIndex + 1}`"
                                    @update:model-value="changed(block)"
                                />
                                <button type="button" class="btn px-2" :aria-label="`Удалить вариант ${optionIndex + 1}`" @click="removeOption(block, optionIndex)">✕</button>
                            </div>
                            <button type="button" class="btn self-start" :disabled="block.data.options.length >= 50" @click="addOption(block)">+ Вариант</button>
                        </fieldset>

                        <div class="flex flex-wrap gap-x-6 gap-y-2 text-sm text-neutral-700">
                            <label v-for="flag in [
                                { key: 'required', label: 'Обязательный' },
                                { key: 'canSelectSeveralOptions', label: 'Несколько ответов' },
                                { key: 'canFreeText', label: 'Свой вариант' },
                                { key: 'optionsWithImages', label: 'Варианты с картинками' },
                            ]" :key="flag.key" class="flex items-center gap-2">
                                <input v-model="block.data[flag.key]" type="checkbox" class="size-4 rounded border-neutral-300" @change="changed(block)" />
                                {{ flag.label }}
                            </label>
                        </div>
                    </template>

                    <div v-else-if="block.type === 'Text'" class="flex flex-col gap-1.5">
                        <RichTextEditor
                            :model-value="block.data.doc"
                            @update:model-value="
                                (doc) => {
                                    block.data.doc = doc;
                                    changed(block);
                                }
                            "
                        />
                        <DateVariableHint />
                    </div>

                    <template v-else>
                        <ul v-if="block.data.images.length" class="flex flex-wrap gap-2">
                            <li v-for="(id, imageIndex) in block.data.images" :key="id" class="relative">
                                <img :src="imageUrl(id)" alt="" class="size-20 rounded-md border border-neutral-200 object-cover" />
                                <button
                                    type="button"
                                    class="btn absolute -right-2 -top-2 size-6 rounded-full p-0"
                                    :aria-label="`Удалить изображение ${imageIndex + 1}`"
                                    @click="removeImage(block, imageIndex)"
                                >
                                    ✕
                                </button>
                            </li>
                        </ul>
                        <ImagePicker
                            v-if="block.data.images.length < 10"
                            v-model="newImage[block.id]"
                            label="Добавить изображение"
                            @update:model-value="(id) => addImage(block, id)"
                        />
                    </template>
                </div>
            </li>
        </ol>

        <div class="flex flex-col gap-3 border-t border-neutral-200 pt-4">
            <div v-for="group in BLOCK_GROUPS" :key="group.code">
                <h3 class="mb-2 text-xs font-medium uppercase tracking-wide text-neutral-500">{{ group.label }}</h3>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="item in BLOCK_CATALOG.filter((entry) => entry.group === group.code)"
                        :key="item.type"
                        type="button"
                        class="btn"
                        :disabled="busy || usedContacts.has(item.type)"
                        @click="add(item.type)"
                    >
                        + {{ item.label }}
                    </button>
                </div>
            </div>
        </div>
    </section>
</template>
