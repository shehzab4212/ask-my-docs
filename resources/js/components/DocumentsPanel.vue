<script setup>
import { onBeforeUnmount, ref, watch } from 'vue';
import { api, errorMessage } from '../api';

const props = defineProps({ documents: Array });
const selected = defineModel('selected', { type: Array, default: () => [] });
const emit = defineEmits(['changed']);

const uploading = ref(false);
const error = ref('');
const dragging = ref(false);
const input = ref(null);
let poll = null;

const statusStyle = {
    pending: 'bg-slate-100 text-slate-700',
    processing: 'bg-amber-100 text-amber-800',
    ready: 'bg-emerald-100 text-emerald-800',
    failed: 'bg-red-100 text-red-700',
};

// Keep refreshing while any document is still being processed.
watch(
    () => props.documents.some((d) => ['pending', 'processing'].includes(d.status)),
    (busy) => {
        clearInterval(poll);
        poll = busy ? setInterval(() => emit('changed'), 1500) : null;
    },
    { immediate: true },
);
onBeforeUnmount(() => clearInterval(poll));

async function upload(files) {
    error.value = '';
    uploading.value = true;
    try {
        for (const file of files) {
            await api.upload(file);
        }
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        uploading.value = false;
        if (input.value) input.value.value = '';
        emit('changed');
    }
}

async function remove(doc) {
    if (!confirm(`Delete "${doc.title}"?`)) return;
    await api.remove(doc.id);
    emit('changed');
}

function onDrop(event) {
    dragging.value = false;
    upload([...event.dataTransfer.files]);
}

const size = (bytes) => (bytes > 1_000_000 ? `${(bytes / 1_000_000).toFixed(1)} MB` : `${Math.ceil(bytes / 1000)} KB`);
</script>

<template>
    <section class="self-start rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <h2 class="font-medium">Documents</h2>

        <label
            class="mt-4 flex cursor-pointer flex-col items-center rounded-lg border-2 border-dashed px-4 py-6 text-center text-sm transition-colors"
            :class="dragging ? 'border-indigo-400 bg-indigo-50' : 'border-slate-300 hover:border-slate-400'"
            @dragover.prevent="dragging = true"
            @dragleave="dragging = false"
            @drop.prevent="onDrop"
        >
            <span class="font-medium text-slate-700">{{ uploading ? 'Uploading…' : 'Drop files or click to upload' }}</span>
            <span class="mt-1 text-slate-500">PDF, TXT or Markdown, up to 10 MB</span>
            <input
                ref="input"
                type="file"
                class="sr-only"
                multiple
                accept=".pdf,.txt,.md"
                :disabled="uploading"
                @change="upload([...$event.target.files])"
            />
        </label>

        <p v-if="error" class="mt-3 text-sm text-red-700">{{ error }}</p>

        <p v-if="!documents.length" class="mt-4 text-sm text-slate-500">
            No documents yet. Run <code class="rounded bg-slate-100 px-1">php artisan askdocs:demo</code> to load a sample.
        </p>

        <ul class="mt-4 divide-y divide-slate-100">
            <li v-for="doc in documents" :key="doc.id" class="flex items-start gap-3 py-3">
                <input
                    v-model="selected"
                    type="checkbox"
                    :value="doc.id"
                    :disabled="doc.status !== 'ready'"
                    class="mt-1"
                    :aria-label="`Only search ${doc.title}`"
                />
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-medium" :title="doc.title">{{ doc.title }}</p>
                    <p class="text-xs text-slate-500">
                        {{ size(doc.size_bytes) }}<template v-if="doc.status === 'ready'"> · {{ doc.passages }} passages</template>
                    </p>
                    <p v-if="doc.error" class="mt-1 text-xs text-red-700">{{ doc.error }}</p>
                </div>
                <span class="rounded-full px-2 py-0.5 text-xs font-medium" :class="statusStyle[doc.status]">{{ doc.status }}</span>
                <button class="text-xs text-slate-400 hover:text-red-600" :aria-label="`Delete ${doc.title}`" @click="remove(doc)">✕</button>
            </li>
        </ul>

        <p v-if="documents.length" class="mt-2 text-xs text-slate-500">
            Tick documents to search only those. Leave all unticked to search everything.
        </p>
    </section>
</template>
